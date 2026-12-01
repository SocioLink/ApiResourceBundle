<?php

	/*
	 * Copyright (c) 2026, Xavier KONGOLO.
	 * All rights reserved.
	 *
	 * This source code is proprietary and confidential.
	 * Unauthorized copying, distribution, modification, publication,
	 * or use of this source code, in whole or in part, is strictly prohibited
	 * without the prior written authorization of the copyright owner.
	 *
	 * Author: Xavier KONGOLO <xsompwe@gmail.com>
	 * Creation Date: 01/12/2026 15:45
	 *
	 * Description: Inventaire des champs exposés d'une entité pour --with-openapi : propriétés publiques ou lues par un accesseur
	 *              public (get, is, has), héritées et issues des traits comprises, sauf readable: false et #[Ignore] (la même
	 *              règle que le test garde-fou généré). Pour chaque champ : le fichier qui le déclare (l'entité, ou un trait /
	 *              une classe parente du projet, documenté alors une seule fois dans ApiDoc), liste ou non (pas d'exemple pour
	 *              une liste), exemple déductible du mapping (identifiant UUID, date, booléen, IRI d'une relation vers une
	 *              ressource) et valeurs de la liste fermée `Assert\Choice` lues dans le code source, sous forme de constantes.
	 */

	declare(strict_types=1);

	namespace SocioLink\ApiResourceBundle\Source;

	use ReflectionClass;
	use ReflectionProperty;
	use ReflectionNamedType;
	use ReflectionUnionType;
	use PhpParser\Node\Arg;
	use PhpParser\Node\Expr\Array_;
	use ApiPlatform\Metadata\ApiProperty;
	use ApiPlatform\Metadata\ApiResource;
	use Doctrine\ORM\Mapping\ClassMetadata;
	use Doctrine\Common\Collections\Collection;

	/**
	 * Champs exposés d'une entité et ce que la documentation peut en déduire.
	 *
	 * @phpstan-type OpenApiExample array{kind: 'uuid'|'datetime'|'date'|'bool'|'iri', path?: string}
	 * @phpstan-type OpenApiField array{
	 *     name: string, owner: string, ownerFile: string, shared: bool, promoted: bool, list: bool,
	 *     example: OpenApiExample|null, choices: list<string>|null
	 * }
	 *
	 * @internal Réservé à l'usage interne du bundle.
	 */
	final class OpenApiFieldInspector {
		/** Attributs du sérialiseur Symfony qui retirent une propriété de la sortie. */
		private const array IGNORE_ATTRIBUTES = ['Symfony\\Component\\Serializer\\Attribute\\Ignore', 'Symfony\\Component\\Serializer\\Annotation\\Ignore'];

		private const string CHOICE_ATTRIBUTE = 'Symfony\\Component\\Validator\\Constraints\\Choice';

		/**
		 * Instructions analysées par fichier (un trait est lu une seule fois par exécution).
		 *
		 * @var array<string, list<\PhpParser\Node\Stmt>|null>
		 */
		private array $parsed = [];

		public function __construct(private readonly PhpSourceEditor $editor, private readonly NamespaceResolver $namespaceResolver, private readonly GeneratorConfig $config) {}

		/**
		 * Champs exposés de l'entité, dans l'ordre de déclaration (classe d'abord, puis parents).
		 *
		 * @param class-string          $entityClass
		 * @param ClassMetadata<object> $metadata
		 *
		 * @return array<string, OpenApiField>
		 */
		public function exposedFields(string $entityClass, ClassMetadata $metadata): array {
			$class  = new ReflectionClass($entityClass);
			$fields = [];

			for ($current = $class; $current !== false; $current = $current->getParentClass()) {
				foreach ($current->getProperties() as $property) {
					$name = $property->getName();

					if (isset($fields[$name]) || $property->isStatic() || !$this->isExposed($class, $property)) {
						continue;
					}

					$owner     = $this->owner($property);
					$ownerFile = str_replace('\\', '/', (string)$owner->getFileName());

					/* Seuls les fichiers du projet sont retouchés (jamais une classe de vendor/). */
					if (!str_starts_with(strtolower($ownerFile), strtolower($this->sourceRoot()) . '/')) {
						continue;
					}

					$fields[$name] = [
						'name'      => $name,
						'owner'     => $owner->getName(),
						'ownerFile' => $ownerFile,
						'shared'    => $owner->getName() !== $entityClass,
						'promoted'  => $property->isPromoted(),
						'list'      => $this->isList($property) || ($metadata->hasAssociation($name) && $metadata->isCollectionValuedAssociation($name)),
						'example'   => $this->example($name, $metadata),
						'choices'   => $this->choices($owner, $name),
					];
				}
			}

			return $fields;
		}

		/* ── Exposition ─── */

		/**
		 * Propriété sérialisée : publique, ou lue par un accesseur public get/is/has de l'entité ; ni readable: false, ni #[Ignore].
		 *
		 * @param ReflectionClass<object> $class
		 */
		private function isExposed(ReflectionClass $class, ReflectionProperty $property): bool {
			foreach ($property->getAttributes(ApiProperty::class) as $attribute) {
				if (($attribute->getArguments()['readable'] ?? true) === false) {
					return false;
				}
			}

			foreach (self::IGNORE_ATTRIBUTES as $ignore) {
				if ($property->getAttributes($ignore) !== []) {
					return false;
				}
			}

			if ($property->isPublic()) {
				return true;
			}

			foreach (['get', 'is', 'has'] as $prefix) {
				$method = $prefix . ucfirst($property->getName());

				if ($class->hasMethod($method) && $class->getMethod($method)->isPublic()) {
					return true;
				}
			}

			return false;
		}

		/**
		 * Classe ou trait qui déclare réellement la propriété : PHP rattache une propriété de trait à la classe qui l'utilise,
		 * on remonte donc les traits (et les traits de traits) de la classe déclarante.
		 *
		 * @return ReflectionClass<object>
		 */
		private function owner(ReflectionProperty $property): ReflectionClass {
			$declaring = $property->getDeclaringClass();

			return $this->traitDeclaring($declaring, $property->getName()) ?? $declaring;
		}

		/**
		 * Trait (le plus profond) qui déclare la propriété, ou null si la classe la déclare elle-même.
		 *
		 * @param ReflectionClass<object> $class
		 *
		 * @return ReflectionClass<object>|null
		 */
		private function traitDeclaring(ReflectionClass $class, string $name): ReflectionClass|null {
			foreach ($class->getTraits() as $trait) {
				if ($trait->hasProperty($name)) {
					return $this->traitDeclaring($trait, $name) ?? $trait;
				}
			}

			return null;
		}

		/* Liste : type array, iterable ou Collection (le schéma de ses éléments porte l'exemple). */
		private function isList(ReflectionProperty $property): bool {
			$type  = $property->getType();
			$types = $type instanceof ReflectionUnionType ? $type->getTypes() : [$type];

			foreach ($types as $named) {
				if ($named instanceof ReflectionNamedType && (in_array($named->getName(), ['array', 'iterable'], true) || is_a($named->getName(), Collection::class, true))) {
					return true;
				}
			}

			return false;
		}

		/* ── Exemples déductibles ─── */

		/**
		 * Exemple déductible du mapping, ou null (à rédiger).
		 *
		 * @param ClassMetadata<object> $metadata
		 *
		 * @return OpenApiExample|null
		 */
		private function example(string $name, ClassMetadata $metadata): array|null {
			if ($metadata->hasField($name)) {
				$type = strtolower((string)$metadata->getTypeOfField($name));

				return match (true) {
					in_array($type, ['uuid', 'uuid_binary', 'guid', 'ulid'], true) => ['kind' => 'uuid'],
					str_starts_with($type, 'datetime')                           => ['kind' => 'datetime'],
					str_starts_with($type, 'date')                               => ['kind' => 'date'],
					$type === 'boolean'                                          => ['kind' => 'bool'],
					default                                                      => null,
				};
			}

			/* Relation vers une ressource : son IRI d'exemple (préfixe de route + collection + UUID d'exemple). */
			if ($metadata->hasAssociation($name) && $metadata->isSingleValuedAssociation($name)) {
				$target = $metadata->getAssociationTargetClass($name);

				if (class_exists($target) && new ReflectionClass($target)->getAttributes(ApiResource::class) !== []) {
					$path = $this->namespaceResolver->getRoutePrefix($target) . '/' . $this->namespaceResolver->toApiPlatformUriBase($this->namespaceResolver->getShortClassName($target)) . '/';

					return ['kind' => 'iri', 'path' => $path];
				}
			}

			return null;
		}

		/* ── Listes fermées ─── */

		/**
		 * Valeurs de `#[Assert\Choice(choices: [...])]` sur la propriété, en expressions autonomes ; null si la propriété n'en
		 * porte pas, si la liste vient d'un callback ou si une valeur n'est ni une constante ni un littéral.
		 *
		 * @param ReflectionClass<object> $owner
		 *
		 * @return list<string>|null
		 */
		private function choices(ReflectionClass $owner, string $name): array|null {
			$file  = (string)$owner->getFileName();
			$stmts = $this->parsed[$file] ??= $this->editor->parse((string)file_get_contents($file));

			if ($stmts === null) {
				return null;
			}

			$class    = $this->editor->findClassLike($stmts, $owner->getShortName());
			$property = $class !== null ? $this->editor->findProperty($class, $name) : null;
			$choice   = $property !== null ? $this->editor->findAttribute($property, self::CHOICE_ATTRIBUTE) : null;

			if ($choice === null || $this->editor->namedArg($choice[1]->args, 'callback') !== null) {
				return null;
			}

			$list = $this->editor->namedArg($choice[1]->args, 'choices') ?? ($choice[1]->args[0] ?? null);

			if (!$list instanceof Arg || ($list->name !== null && $list->name->toString() !== 'choices') || !$list->value instanceof Array_) {
				return null;
			}

			$source = (string)file_get_contents($file);
			$values = [];

			foreach ($list->value->items as $item) {
				$expression = $this->editor->portableExpression($source, $item->value, $owner->getName());

				if ($expression === null) {
					return null;
				}

				$values[] = $expression;
			}

			return $values;
		}

		/* Racine absolue des sources du projet, séparateurs « / ». */
		private function sourceRoot(): string {
			return $this->config->projectDir . '/' . trim($this->config->sourceDir, '/');
		}
	}
