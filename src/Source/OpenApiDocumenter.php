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
	 * Creation Date: 01/12/2026 16:00
	 *
	 * Description: Squelettes de la documentation OpenAPI (--with-openapi), posés sur le code tel qu'il est, généré à l'instant
	 *              ou des mois plus tôt : rien de rédigé n'est jamais écrasé, seul ce qui manque est ajouté.
	 *              Par entité : dans chaque #[ApiResource] (principal et sous-ressources), `description:` de la ressource,
	 *              `openapi: new OpenApiOperation(...)` et `security:` sur chaque opération qui n'en a pas (rôles
	 *              ROLE_<ENTITÉ>_READ / _WRITE, jetons administrateur) ; #[ApiProperty(description, example)] sur chaque champ
	 *              exposé déclaré dans l'entité ; dans ses DTO, #[ApiProperty] documenté (required: true sur NotBlank /
	 *              NotNull) à la place de #[ApiProperty(description: '')] ; classe de textes <Entité>OpenApi créée ou
	 *              complétée des seules constantes que ce code référence.
	 *              En fin d'exécution : ApiDoc créée ou complétée (fragments communs, champs des traits et classes parentes),
	 *              #[ApiProperty] posé une seule fois sur les propriétés des traits et parents, décorateur OpenApiFactory et
	 *              test garde-fou créés s'ils manquent.
	 */

	declare(strict_types=1);

	namespace SocioLink\ApiResourceBundle\Source;

	use Throwable;
	use PhpParser\Node;
	use PhpParser\NodeFinder;
	use PhpParser\Node\Arg;
	use PhpParser\Node\Expr\New_;
	use PhpParser\Node\Expr\Array_;
	use PhpParser\Node\Stmt\Property;
	use PhpParser\Node\Stmt\ClassLike;
	use Doctrine\ORM\Mapping\ClassMetadata;
	use Symfony\Component\Filesystem\Filesystem;
	use Symfony\Component\Console\Style\SymfonyStyle;

	/**
	 * Pose et complète la documentation OpenAPI des ressources, sans jamais écraser un texte.
	 *
	 * Service à état : les champs partagés (traits, classes parentes) et les modules rencontrés sont accumulés pendant
	 * l'exécution, puis écrits une seule fois par finishRun().
	 *
	 * @phpstan-import-type OpenApiField from OpenApiFieldInspector
	 * @phpstan-import-type OpenApiConstant from OpenApiBuilder
	 *
	 * @internal Réservé à l'usage interne de la commande generate:resource.
	 */
	final class OpenApiDocumenter {
		private const string API_RESOURCE   = 'ApiPlatform\\Metadata\\ApiResource';
		private const string API_PROPERTY   = 'ApiPlatform\\Metadata\\ApiProperty';
		private const string LINK           = 'ApiPlatform\\Metadata\\Link';
		private const string OPERATION_USE  = 'ApiPlatform\\OpenApi\\Model\\Operation as OpenApiOperation';
		private const array  REQUIRED_RULES = ['Symfony\\Component\\Validator\\Constraints\\NotBlank', 'Symfony\\Component\\Validator\\Constraints\\NotNull'];

		/**
		 * Champs déclarés dans un trait ou une classe parente : propriétaire → nom → champ.
		 *
		 * @var array<string, array<string, OpenApiField>>
		 */
		private array $sharedFields = [];

		/**
		 * Modules (sous-espaces des entités) rencontrés, pour les libellés de départ du décorateur.
		 *
		 * @var array<string, true>
		 */
		private array $modules = [];

		private readonly Filesystem $filesystem;

		public function __construct(
			private readonly PhpSourceEditor       $editor,
			private readonly OpenApiFieldInspector $inspector,
			private readonly OpenApiBuilder        $builder,
			private readonly OpenApiNaming         $naming,
			private readonly NamespaceResolver     $namespaceResolver,
			private readonly FieldAnalyser         $fieldAnalyser,
			private readonly GeneratorConfig       $config,
		) {
			$this->filesystem = new Filesystem();
		}

		/* ── Par entité ─── */

		/**
		 * Documente une entité : son fichier, ses DTO et sa classe de textes.
		 *
		 * @param class-string          $entityClass
		 * @param ClassMetadata<object> $metadata
		 *
		 * @return array<string, string> Clé de résultat → chemin écrit (ou simulé), 'unchanged' ou 'error'
		 */
		public function documentEntity(string $entityClass, ClassMetadata $metadata, GenerationOptions $options, SymfonyStyle $io): array {
			$entityName = $this->namespaceResolver->getShortClassName($entityClass);
			$openApi    = $this->namespaceResolver->getOpenApiClass($entityClass);
			$sub        = $this->namespaceResolver->getSubPath($entityClass);

			if ($sub !== '') {
				$this->modules[$sub] = true;
			}

			$fields = $this->inspector->exposedFields($entityClass, $metadata);

			foreach ($fields as $name => $field) {
				if ($field['shared']) {
					$this->sharedFields[$field['owner']][$name] = $field;
				}
			}

			$context = [
				'entityName'  => $entityName,
				'openApi'     => $this->namespaceResolver->getShortClassName($openApi),
				'openApiFqcn' => $openApi,
				'apiDoc'      => $this->namespaceResolver->getShortClassName($this->config->openapiSharedClass),
				'fields'      => $fields,
				'booleans'    => array_map('strval', array_keys($this->fieldAnalyser->getBooleanFields($this->fieldAnalyser->getEntityFields($metadata)))),
				'uploads'     => $this->uploadSegments($entityClass),
				'dtoOnly'     => [],
			];

			$results = [];

			/* 1. Fichier de l'entité : #[ApiResource] puis propriétés. */
			$entityPath                = $this->namespaceResolver->entityFilePath($entityClass);
			$entitySource              = (string)file_get_contents($entityPath);
			$documented                = $this->documentEntitySource($entitySource, $entityName, $context);
			$results['openapi:entity'] = $documented === null ? 'unchanged' : $this->write($entityPath, $documented, $options, $io);
			$entitySource              = $documented ?? $entitySource;

			/* 2. DTO de l'entité. */
			$dtoSources = [];

			foreach ($this->dtoFiles($entityClass) as $dtoPath) {
				$dtoSource = (string)file_get_contents($dtoPath);
				$patched   = $this->documentDtoSource($dtoSource, $context);
				$key       = 'openapi:' . basename($dtoPath, '.php');

				$results[$key] = $patched === null ? 'unchanged' : $this->write($dtoPath, $patched, $options, $io);
				$dtoSources[]  = $patched ?? $dtoSource;
			}

			/* 3. Classe de textes : les constantes que l'entité et ses DTO référencent. */
			$referenced = $this->referencedConstants($context['openApi'], [$entitySource, ...$dtoSources]);
			$catalogue  = $this->entityCatalogue($context);
			$constants  = [];

			foreach ($referenced as $name) {
				$constants[$name] = $catalogue[$name] ?? $this->builder->text($this->groupOf($name));
			}

			$results['openapi:class'] = $this->writeTextClass(
				$this->namespaceResolver->openApiFilePath($entityClass), $openApi, $constants, $options, $io,
				"Textes OpenAPI de la ressource {$entityClass} : description de la ressource, résumés et descriptions des opérations, descriptions et exemples des champs",
				"Textes OpenAPI (description, résumés, descriptions, exemples) de la ressource {$entityClass}.",
			);

			return $results;
		}

		/* ── Fin d'exécution ─── */

		/**
		 * Écrit les fichiers communs : ApiDoc, attributs des traits et classes parentes, décorateur, test garde-fou.
		 *
		 * @return array<string, string> Clé de résultat → chemin écrit (ou simulé), 'unchanged' ou 'skipped'
		 */
		public function finishRun(GenerationOptions $options, SymfonyStyle $io): array {
			$results   = [];
			$apiDoc    = $this->namespaceResolver->getShortClassName($this->config->openapiSharedClass);
			$constants = $this->builder->apiDocConstants();

			/* Champs partagés : attribut sur la propriété du trait / parent, rédaction dans ApiDoc. */
			foreach ($this->sharedFields as $owner => $fields) {
				$file   = reset($fields)['ownerFile'];
				$source = (string)file_get_contents($file);

				foreach ($fields as $field) {
					$constants += array_map(static fn(array $constant): array => ['group' => 'Champs partagés (traits et classes parentes)'] + $constant, $this->builder->fieldConstants($field, 'self'));
				}

				$patched = $this->documentSharedOwner($source, $this->namespaceResolver->getShortClassName($owner), $fields, $apiDoc);

				$results['openapi:' . $this->namespaceResolver->getShortClassName($owner)] = $patched === null ? 'unchanged' : $this->write($file, $patched, $options, $io);
			}

			/* Groupe des champs partagés dans une ApiDoc neuve (le merge les ajoute sans groupe). */
			foreach ($constants as $name => $constant) {
				if (str_starts_with($name, 'FIELD_')) {
					$constants[$name]['group'] = 'Champs partagés (traits et classes parentes)';
				}
			}

			$results['openapi:ApiDoc'] = $this->writeTextClass(
				$this->namespaceResolver->namespaceToDir($this->config->openapiSharedClass) . '.php', $this->config->openapiSharedClass, $constants, $options, $io,
				'Textes partagés de la documentation OpenAPI : exemples, erreurs de la passerelle Developer et de l\'API, phrases communes, phrase du rôle requis et champs déclarés dans les traits et classes parentes',
				'Textes partagés de la documentation OpenAPI (constantes seulement : utilisables dans les attributs).',
			);

			/* Décorateur et garde-fou : créés une seule fois, jamais réécrits. */
			$decorator = $this->namespaceResolver->namespaceToDir($this->config->openapiNamespace . '\\OpenApiFactory') . '.php';
			$results['openapi:OpenApiFactory'] = file_exists($decorator) ? 'unchanged' : $this->write($decorator, $this->builder->renderDecorator(array_keys($this->modules)), $options, $io);

			$guard = $this->config->projectDir . '/' . $this->config->guardTestDirectory . '/OpenApiDocumentationTest.php';
			$results['openapi:OpenApiDocumentationTest'] = file_exists($guard) ? 'unchanged' : $this->write($guard, $this->builder->renderGuardTest(), $options, $io);

			$this->sharedFields = [];
			$this->modules      = [];

			return $results;
		}

		/* ── Fichier de l'entité ─── */

		/**
		 * Source de l'entité documentée, ou null si rien ne manque (ou si le fichier est illisible).
		 *
		 * @param array<string, mixed> $context
		 */
		private function documentEntitySource(string $source, string $entityName, array &$context): string|null {
			$stmts = $this->editor->parse($source);
			$class = $stmts !== null ? $this->editor->findClassLike($stmts, $entityName) : null;

			if (!$class instanceof ClassLike) {
				return null;
			}

			$edits   = [];
			$imports = [];

			foreach ($this->editor->findAttributes($class, self::API_RESOURCE) as $resource) {
				[$resourceEdits, $resourceImports] = $this->documentResource($source, $resource, $context);
				array_push($edits, ...$resourceEdits);
				array_push($imports, ...$resourceImports);
			}

			/* Propriétés déclarées dans l'entité elle-même (les autres sont documentées dans leur trait ou parent). */
			foreach ($context['fields'] as $field) {
				if ($field['shared'] || $field['promoted']) {
					continue;
				}

				$property = $this->editor->findProperty($class, $field['name']);

				if ($property === null || $this->editor->findAttribute($property, self::API_PROPERTY) !== null) {
					continue;
				}

				$edits[]   = $this->insertAttribute($source, $property, $this->propertyAttribute($context['openApi'], $field, false));
				$imports[] = self::API_PROPERTY;
			}

			if ($edits === []) {
				return null;
			}

			$source = $this->editor->apply($source, $edits);

			/* Imports : la classe de textes dès qu'elle est référencée. */
			if (preg_match('/(?<![\\\\\w])' . preg_quote($context['openApi'], '/') . '::/', $source) === 1) {
				$imports[] = $this->openApiFqcn($context);
			}

			return $this->editor->addUses($source, $imports);
		}

		/**
		 * Modifications d'un #[ApiResource] : description de la ressource, openapi et security de ses opérations.
		 *
		 * @param array<string, mixed> $context
		 *
		 * @return array{list<array{int, int, string}>, list<string>} [modifications, imports]
		 */
		private function documentResource(string $source, Node\Attribute $resource, array $context): array {
			$edits      = [];
			$imports    = [];
			$parentName = $this->subResourceParent($resource);
			$isMain     = $this->editor->namedArg($resource->args, 'uriTemplate') === null;

			/* description: sur la ressource principale seulement (une sous-ressource partage la description de l'enfant). */
			if ($isMain && $this->editor->namedArg($resource->args, 'description') === null) {
				$edits[] = $this->insertFirstArgument($source, $resource, "description: {$context['openApi']}::RESOURCE_DESC");
			}

			foreach (['operations' => false, 'graphQlOperations' => true] as $argName => $graphQl) {
				$arg = $this->editor->namedArg($resource->args, $argName);

				if ($arg === null || !$arg->value instanceof Array_) {
					continue;
				}

				$additions = [];

				foreach ($arg->value->items as $index => $item) {
					if (!$item->value instanceof New_ || !$item->value->class instanceof Node\Name) {
						continue;
					}

					$added = $this->operationAdditions($source, $item->value, $parentName, $context, $graphQl);

					if ($added !== []) {
						$additions[$index] = $added;
					}
				}

				if ($additions === []) {
					continue;
				}

				array_push($edits, ...$this->rebuildOperations($source, $arg->value, $additions));

				if (!$graphQl) {
					$imports[] = self::OPERATION_USE;
					$imports[] = $this->config->openapiSharedClass;
				}
			}

			return [$edits, $imports];
		}

		/**
		 * Arguments à ajouter à une opération : openapi (REST) et security, s'ils manquent.
		 *
		 * @param array<string, mixed> $context
		 *
		 * @return list<string>
		 */
		private function operationAdditions(string $source, New_ $operation, string|null $parentName, array $context, bool $graphQl): array {
			$class    = ltrim($operation->class->toString(), '\\');
			$security = $this->editor->namedArg($operation->args, 'security');
			$role     = $this->role($class, $context['entityName']);
			$added    = [];

			if (!$graphQl && $this->naming->isRestOperation($class) && $this->editor->namedArg($operation->args, 'openapi') === null) {
				$uriTemplate = $this->editor->namedArg($operation->args, 'uriTemplate');
				$template    = $uriTemplate?->value instanceof Node\Scalar\String_ ? $uriTemplate->value->value : null;
				$key         = $this->naming->operationKey($class, $template, $parentName, $context['booleans'], $context['uploads']);

				/* Un security écrit à la main garde son rôle : la phrase cite ce rôle-là, ou aucun s'il n'est pas lisible. */
				$cited = $security === null ? $role : $this->roleIn($this->editor->text($source, $security));

				$added[] = sprintf(
					'openapi: new OpenApiOperation(summary: %1$s::%2$s_SUMMARY, description: %1$s::%2$s_DESC . %3$s::%4$s%5$s)',
					$context['openApi'], $key, $context['apiDoc'], $this->naming->errorsConstant($key, $context['booleans']), $this->roleSentence($cited, $context['apiDoc']),
				);
			}

			if ($security === null && $role !== null && ($graphQl || $this->naming->isRestOperation($class))) {
				$added[] = 'security: ' . $this->securityExpression($role);
			}

			return $added;
		}

		/* ── DTO ─── */

		/**
		 * Source d'un DTO documentée, ou null si rien ne manque.
		 *
		 * Une propriété sans #[ApiProperty], ou avec #[ApiProperty(description: '')] (jamais rédigé), reçoit l'attribut
		 * documenté ; un attribut déjà rédigé n'est pas touché.
		 *
		 * @param array<string, mixed> $context
		 */
		private function documentDtoSource(string $source, array &$context): string|null {
			$stmts = $this->editor->parse($source);

			if ($stmts === null) {
				return null;
			}

			$edits   = [];
			$imports = [];

			foreach (new NodeFinder()->findInstanceOf($stmts, ClassLike::class) as $class) {
				foreach ($class->getProperties() as $property) {
					if (!$property->isPublic() || $property->isStatic() || count($property->props) !== 1) {
						continue;
					}

					$name     = $property->props[0]->name->toString();
					$existing = $this->editor->findAttribute($property, self::API_PROPERTY);

					if ($existing !== null && !$this->isBlankApiProperty($existing)) {
						continue;
					}

					$field = $context['fields'][$name] ?? null;

					if ($field === null) {
						/* Champ propre au DTO (ex. fichier d'un upload) : rédigé dans la classe de textes de l'entité. */
						$field                       = ['name' => $name, 'owner' => '', 'ownerFile' => '', 'shared' => false, 'promoted' => false, 'list' => $this->isListType($property->type), 'example' => null, 'choices' => null];
						$context['dtoOnly'][$name] = $field;
					}

					$holder    = $field['shared'] ? $context['apiDoc'] : $context['openApi'];
					$attribute = $this->propertyAttribute($holder, $field, $this->isRequired($property));

					$edits[]   = $existing !== null
						? [$existing[0]->getStartFilePos(), $existing[0]->getEndFilePos() + 1, $attribute]
						: $this->insertAttribute($source, $property, $attribute);
					$imports[] = self::API_PROPERTY;
					$imports[] = $field['shared'] ? $this->config->openapiSharedClass : $this->openApiFqcn($context);
				}
			}

			if ($edits === []) {
				return null;
			}

			$source = $this->editor->apply($source, $edits);

			/* La docblock générée décrivait l'échafaudage vide : elle renvoie désormais à la classe de textes. */
			$source = (string)preg_replace(
				"/#\\[ApiProperty\\(description: ''\\)\\] : compléter la description \\(en français\\) d'après(\\R[ \\t]*\\*[ \\t]*)la feuille de route front\\. Une description vide est refusée par le test d'architecture de l'API\\./u",
				'#[ApiProperty] : description et exemple se rédigent dans la classe de textes OpenApi${1}(constantes FIELD_*), contrôlée par le test garde-fou OpenApiDocumentationTest.',
				$source,
			);

			return $this->editor->addUses($source, $imports);
		}

		/**
		 * #[ApiProperty] jamais rédigé : seul dans son groupe, sans argument ou avec le seul argument description: ''.
		 *
		 * @param array{Node\AttributeGroup, Node\Attribute} $existing
		 */
		private function isBlankApiProperty(array $existing): bool {
			[$group, $attribute] = $existing;

			if (count($group->attrs) !== 1) {
				return false;
			}

			if ($attribute->args === []) {
				return true;
			}

			$description = $this->editor->namedArg($attribute->args, 'description');

			return count($attribute->args) === 1 && $description?->value instanceof Node\Scalar\String_ && trim($description->value->value) === '';
		}

		/*
		 * Propriété obligatoire : NotNull, ou NotBlank sans allowNull: true (un PATCH partiel déclare NotBlank(allowNull: true) :
		 * le champ y est facultatif, seulement non vide s'il est envoyé).
		 */
		private function isRequired(Property $property): bool {
			foreach (self::REQUIRED_RULES as $rule) {
				$found = $this->editor->findAttribute($property, $rule);

				if ($found === null) {
					continue;
				}

				$allowNull = $this->editor->namedArg($found[1]->args, 'allowNull');

				if (!$allowNull?->value instanceof Node\Expr\ConstFetch || strtolower($allowNull->value->name->toString()) !== 'true') {
					return true;
				}
			}

			return false;
		}

		/* Type liste d'une propriété de DTO : array, iterable ou Collection (nullable ou union compris). */
		private function isListType(Node|null $type): bool {
			if ($type instanceof Node\NullableType) {
				return $this->isListType($type->type);
			}

			if ($type instanceof Node\UnionType) {
				foreach ($type->types as $member) {
					if ($this->isListType($member)) {
						return true;
					}
				}

				return false;
			}

			$name = $type instanceof Node\Identifier || $type instanceof Node\Name ? ltrim($type->toString(), '\\') : '';

			return in_array(strtolower($name), ['array', 'iterable'], true) || $name === 'Doctrine\\Common\\Collections\\Collection';
		}

		/**
		 * Fichiers des DTO de l'entité (dossier DTO/<Sous-espace>/<Entité>/).
		 *
		 * @return list<string>
		 */
		private function dtoFiles(string $entityClass): array {
			$dir = $this->namespaceResolver->namespaceToDir($this->namespaceResolver->getDtoNamespace($entityClass));

			if (!is_dir($dir)) {
				return [];
			}

			$files = glob($dir . '/*.php') ?: [];
			sort($files);

			return $files;
		}

		/* ── Traits et classes parentes ─── */

		/**
		 * Source d'un trait ou d'une classe parente dont les champs exposés reçoivent #[ApiProperty] (textes dans ApiDoc),
		 * ou null si rien ne manque.
		 *
		 * @param array<string, OpenApiField> $fields
		 */
		private function documentSharedOwner(string $source, string $ownerName, array $fields, string $apiDoc): string|null {
			$stmts = $this->editor->parse($source);
			$class = $stmts !== null ? $this->editor->findClassLike($stmts, $ownerName) : null;

			if (!$class instanceof ClassLike) {
				return null;
			}

			$edits = [];

			foreach ($fields as $field) {
				$property = $field['promoted'] ? null : $this->editor->findProperty($class, $field['name']);

				if ($property !== null && $this->editor->findAttribute($property, self::API_PROPERTY) === null) {
					$edits[] = $this->insertAttribute($source, $property, $this->propertyAttribute($apiDoc, $field, false));
				}
			}

			if ($edits === []) {
				return null;
			}

			return $this->editor->addUses($this->editor->apply($source, $edits), [self::API_PROPERTY, $this->config->openapiSharedClass]);
		}

		/* ── Classes de textes ─── */

		/**
		 * Crée la classe de textes, ou y ajoute les constantes manquantes.
		 *
		 * @param array<string, OpenApiConstant> $constants
		 *
		 * @return string 'unchanged' | chemin écrit (ou simulé)
		 */
		private function writeTextClass(string $path, string $fqcn, array $constants, GenerationOptions $options, SymfonyStyle $io, string $fileDescription, string $classDoc): string {
			if ($constants === []) {
				return 'unchanged';
			}

			$uses = $fqcn === $this->config->openapiSharedClass ? [] : [$this->config->openapiSharedClass];

			if (!file_exists($path)) {
				$needed = $uses !== [] && $this->references($constants, $uses[0]) ? $uses : [];

				return $this->write($path, $this->builder->renderClass($fqcn, $fileDescription, $classDoc, $constants, $needed), $options, $io);
			}

			$merged = $this->builder->merge((string)file_get_contents($path), $constants, $uses);

			return $merged === null ? 'unchanged' : $this->write($path, $merged[0], $options, $io);
		}

		/**
		 * Définitions disponibles pour la classe de textes d'une entité : description de la ressource et champs (de l'entité
		 * et propres aux DTO). Les résumés et descriptions d'opérations sont des textes génériques (groupOf()).
		 *
		 * @param array<string, mixed> $context
		 *
		 * @return array<string, OpenApiConstant>
		 */
		private function entityCatalogue(array $context): array {
			$catalogue = ['RESOURCE_DESC' => $this->builder->text('Ressource')];

			foreach ([...array_values($context['fields']), ...array_values($context['dtoOnly'])] as $field) {
				if (!$field['shared']) {
					$catalogue += $this->builder->fieldConstants($field, $context['apiDoc']);
				}
			}

			return $catalogue;
		}

		/**
		 * Constantes de la classe de textes référencées dans des sources, dans l'ordre : ressource, opérations, champs.
		 *
		 * @param list<string> $sources
		 *
		 * @return list<string>
		 */
		private function referencedConstants(string $openApiShort, array $sources): array {
			$names = [];

			foreach ($sources as $source) {
				preg_match_all('/(?<![\\\\\w])' . preg_quote($openApiShort, '/') . '::([A-Z][A-Z0-9_]*)/', $source, $matches);
				array_push($names, ...$matches[1]);
			}

			$names = array_values(array_unique($names));
			$rank  = static fn(string $name): int => match (true) {
				$name === 'RESOURCE_DESC'          => 0,
				str_starts_with($name, 'FIELD_') => 2,
				default                            => 1,
			};

			usort($names, static fn(string $a, string $b): int => [$rank($a), array_search($a, $names, true)] <=> [$rank($b), array_search($b, $names, true)]);

			return $names;
		}

		private function groupOf(string $name): string {
			return match (true) {
				$name === 'RESOURCE_DESC'          => 'Ressource',
				str_starts_with($name, 'FIELD_') => 'Champs',
				default                            => 'Opérations',
			};
		}

		/**
		 * @param array<string, OpenApiConstant> $constants
		 */
		private function references(array $constants, string $fqcn): bool {
			$short = $this->namespaceResolver->getShortClassName($fqcn);

			foreach ($constants as $constant) {
				if (preg_match('/(?<![\\\\\w])' . preg_quote($short, '/') . '::/', $constant['value']) === 1) {
					return true;
				}
			}

			return false;
		}

		/* ── Textes d'attributs ─── */

		/**
		 * #[ApiProperty] documenté d'un champ : description, exemple (sauf liste), required (DTO), libellés d'une liste fermée.
		 *
		 * Paramètre $holder : nom court de la classe qui porte les constantes (<Entité>OpenApi ou ApiDoc).
		 *
		 * @param OpenApiField $field
		 */
		private function propertyAttribute(string $holder, array $field, bool $required): string {
			$key  = $this->naming->fieldKey($field['name']);
			$args = ["description: {$holder}::{$key}"];

			if (!$field['list']) {
				$args[] = "example: {$holder}::{$key}_EXAMPLE";
			}

			if ($required) {
				$args[] = 'required: true';
			}

			if ($field['choices'] !== null) {
				$args[] = "openapiContext: ['x-enumDescriptions' => {$holder}::{$key}_CHOICES]";
			}

			return '#[ApiProperty(' . implode(', ', $args) . ')]';
		}

		/* Phrase du rôle requis en fin de description, ou rien sans rôle. */
		private function roleSentence(string|null $role, string $apiDoc): string {
			if ($role === null) {
				return '';
			}

			$end = $this->config->rolesAdmin !== null ? "{$apiDoc}::ROLE_ADMIN" : "'.'";

			return " . {$apiDoc}::ROLE_REQUIRED . '`{$role}`' . {$end}";
		}

		/* Rôle requis par une opération selon la convention configurée, ou null si les rôles sont désactivés. */
		private function role(string $operationClass, string $entityName): string|null {
			if (!$this->config->rolesEnabled) {
				return null;
			}

			return $this->naming->role($this->naming->isRead($operationClass) ? $this->config->rolesRead : $this->config->rolesWrite, $entityName);
		}

		/* Expression security : le rôle administrateur ouvre tout, sinon le rôle de l'opération. */
		private function securityExpression(string $role): string {
			$checks = [...($this->config->rolesAdmin !== null ? ["is_granted('{$this->config->rolesAdmin}')"] : []), "is_granted('{$role}')"];

			return '"' . implode(' or ', $checks) . '"';
		}

		/* Rôle cité dans un security écrit à la main (le premier is_granted qui n'est pas le rôle administrateur), ou null. */
		private function roleIn(string $security): string|null {
			preg_match_all("/is_granted\\(\\s*['\"](ROLE_[A-Z0-9_]+)['\"]/", $security, $matches);

			foreach ($matches[1] as $role) {
				if ($role !== $this->config->rolesAdmin) {
					return $role;
				}
			}

			return null;
		}

		/* ── Retouches de code ─── */

		/**
		 * Reconstruit une liste d'opérations où certaines reçoivent des arguments : chaque opération modifiée s'écrit un
		 * argument par ligne (uriTemplate d'abord, puis les ajouts, puis les arguments existants, tels quels). Une liste
		 * qui contient un commentaire n'est pas reconstruite : seules ses opérations modifiées sont remplacées.
		 *
		 * @param array<int, list<string>> $additions Index de l'élément → arguments à ajouter
		 *
		 * @return list<array{int, int, string}>
		 */
		private function rebuildOperations(string $source, Array_ $array, array $additions): array {
			$eol        = $this->editor->eol($source);
			$unit       = $this->editor->indentUnit($source);
			$baseIndent = $this->editor->lineIndent($source, $array->getStartFilePos());
			$itemIndent = $baseIndent . $unit;

			if ($this->editor->containsComment($this->editor->text($source, $array))) {
				$edits = [];

				foreach ($additions as $index => $added) {
					$item = $array->items[$index]->value;

					if (!$item instanceof New_) {
						continue;
					}

					$indent  =$this->editor->startsLine($source, $item->getStartFilePos()) ? $this->editor->lineIndent($source, $item->getStartFilePos()) : $itemIndent;
					$edits[] = [$item->getStartFilePos(), $item->getEndFilePos() + 1, $this->operationText($source, $item, $added, $indent, $unit, $eol)];
				}

				return $edits;
			}

			$lines = [];

			foreach ($array->items as $index => $item) {
				$text    =isset($additions[$index]) && $item->value instanceof New_
					? $this->operationText($source, $item->value, $additions[$index], $itemIndent, $unit, $eol)
					: $this->editor->text($source, $item);
				$lines[] = $itemIndent . $text . ',';
			}

			return [[$array->getStartFilePos(), $array->getEndFilePos() + 1, '[' . $eol . implode($eol, $lines) . $eol . $baseIndent . ']']];
		}

		/**
		 * Texte d'une opération reconstruite, un argument par ligne.
		 *
		 * @param list<string> $added
		 */
		private function operationText(string $source, New_ $operation, array $added, string $indent, string $unit, string $eol): string {
			$uriTemplate = [];
			$others      = [];

			foreach ($operation->args as $arg) {
				$text = $this->editor->text($source, $arg);

				if ($arg instanceof Arg && $arg->name?->toString() === 'uriTemplate') {
					$uriTemplate[] = $text;
				}
				else {
					$others[] = $text;
				}
			}

			$args  = [...$uriTemplate, ...$added, ...$others];
			$class = $this->editor->text($source, $operation->class);

			return "new {$class}(" . $eol . implode($eol, array_map(static fn(string $arg): string => $indent . $unit . $arg . ',', $args)) . $eol . $indent . ')';
		}

		/**
		 * Insère un argument en tête d'un attribut : sur sa propre ligne si les arguments sont un par ligne.
		 *
		 * @return array{int, int, string}
		 */
		private function insertFirstArgument(string $source, Node\Attribute $attribute, string $argument): array {
			$first = $attribute->args[0] ?? null;

			if ($first === null) {
				/* #[ApiResource] sans parenthèses ni argument : on réécrit l'attribut entier. */
				return [$attribute->getStartFilePos(), $attribute->getEndFilePos() + 1, $this->editor->text($source, $attribute->name) . "({$argument})"];
			}

			$start = $first->getStartFilePos();

			if ($this->editor->startsLine($source, $start)) {
				return [$start, $start, $argument . ',' . $this->editor->eol($source) . $this->editor->lineIndent($source, $start)];
			}

			return [$start, $start, $argument . ', '];
		}

		/**
		 * Insère un attribut sur sa propre ligne, juste avant la déclaration de la propriété (après ses autres attributs).
		 *
		 * @return array{int, int, string}
		 */
		private function insertAttribute(string $source, Property $property, string $attribute): array {
			$indent = $this->editor->lineIndent($source, $property->getStartFilePos());
			$eol    = $this->editor->eol($source);

			if ($property->attrGroups !== []) {
				$at = end($property->attrGroups)->getEndFilePos() + 1;

				return [$at, $at, $eol . $indent . $attribute];
			}

			$at = $this->editor->lineStart($source, $property->getStartFilePos());

			return [$at, $at, $indent . $attribute . $eol];
		}

		/* ── Divers ─── */

		/* Parent d'une sous-ressource : la classe du Link de uriVariables (fromClass), ou null pour une ressource principale. */
		private function subResourceParent(Node\Attribute $resource): string|null {
			if ($this->editor->namedArg($resource->args, 'uriTemplate') === null) {
				return null;
			}

			$variables = $this->editor->namedArg($resource->args, 'uriVariables');

			foreach ($variables !== null ? new NodeFinder()->findInstanceOf($variables, New_::class) : [] as $link) {
				$from = $this->editor->namedArg($link->args, 'fromClass');

				if ($link->class instanceof Node\Name && ltrim($link->class->toString(), '\\') === self::LINK
				    && $from?->value instanceof Node\Expr\ClassConstFetch && $from->value->class instanceof Node\Name) {
					return $this->namespaceResolver->getShortClassName($from->value->class->toString());
				}
			}

			return null;
		}

		/**
		 * Segments d'URI des endpoints d'upload de l'entité → suffixe de propriété (ex. 'image' → 'Image').
		 *
		 * @return array<string, string>
		 */
		private function uploadSegments(string $entityClass): array {
			$segments = [];

			try {
				foreach ($this->fieldAnalyser->detectUploadFields($entityClass) as $upload) {
					$segments[$upload['uriSegment']] = $upload['propSuffix'];
				}
			}
			catch (Throwable) {
				/* Pas d'upload lisible : les opérations d'upload éventuelles prennent une clé générique. */
			}

			return $segments;
		}

		/**
		 * FQCN de la classe de textes de l'entité en cours.
		 *
		 * @param array<string, mixed> $context
		 */
		private function openApiFqcn(array $context): string {
			return $context['openApiFqcn'];
		}

		/*
		 * Écrit un fichier (ou le simule en --dry-run / --preview). Retourne son chemin s'il est créé, 'documented' s'il
		 * existait et vient d'être complété.
		 */
		private function write(string $path, string $content, GenerationOptions $options, SymfonyStyle $io): string {
			$existed = file_exists($path);

			if ($options->preview) {
				$io->newLine();
				$io->section(sprintf('📄 %s', str_replace($this->config->projectDir . '/', '', str_replace('\\', '/', $path))));
				$io->write($content);
			}

			if (!$options->isReadOnly()) {
				$this->filesystem->dumpFile($path, $content);
			}

			return $existed ? 'documented' : $path;
		}
	}
