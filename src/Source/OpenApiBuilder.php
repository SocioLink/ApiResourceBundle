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
	 * Creation Date: 14/11/2026
	 *
	 * Description: Code des fichiers de documentation de --with-openapi : classes de textes <Entité>OpenApi et classe partagée
	 *              ApiDoc (constantes typées : textes à rédiger en chaînes vides, exemples, libellés des listes fermées),
	 *              décorateur OpenApiFactory (x-tagGroups par module) et test garde-fou OpenApiDocumentationTest.
	 *              Une classe de textes existante n'est JAMAIS réécrite : merge() n'y ajoute que les constantes manquantes
	 *              (et leurs imports), sans toucher aux textes déjà rédigés.
	 */

	declare(strict_types=1);

	namespace SocioLink\ApiResourceBundle\Source;

	use Twig\Environment;
	use Symfony\Component\DependencyInjection\Attribute\Autowire;

	/**
	 * Produit le code des fichiers de documentation OpenAPI et complète les classes de textes existantes.
	 *
	 * Une constante est décrite par son type PHP (string, mixed, array), son expression (expression constante, utilisable
	 * telle quelle dans un attribut) et le groupe sous lequel elle s'affiche dans une classe neuve.
	 *
	 * @phpstan-import-type OpenApiField from OpenApiFieldInspector
	 * @phpstan-type OpenApiConstant array{type: string, value: string, group: string}
	 *
	 * @internal Réservé à l'usage interne de la commande generate:resource.
	 */
	final readonly class OpenApiBuilder {
		/* $twig est le moteur de gabarits dédié du bundle (service sociolink_api_resource.twig). */
		public function __construct(
			private NamespaceResolver                                               $namespaceResolver,
			private OpenApiNaming                                                   $naming,
			private GeneratorConfig                                                 $config,
			private PhpSourceEditor                                                 $editor,
			#[Autowire(service: 'sociolink_api_resource.twig')] private Environment $twig,
		) {}

		/* ── Constantes ─── */

		/**
		 * Texte à rédiger : une chaîne vide.
		 *
		 * @return OpenApiConstant
		 */
		public function text(string $group): array {
			return ['type' => 'string', 'value' => "''", 'group' => $group];
		}

		/**
		 * Constantes d'un champ : FIELD_<CHAMP> (description), FIELD_<CHAMP>_EXAMPLE (sauf liste) et FIELD_<CHAMP>_CHOICES
		 * (libellés de la liste fermée, clés tirées des mêmes constantes que l'Assert\Choice).
		 *
		 * Paramètre $apiDoc : référence à la classe partagée depuis la classe qui reçoit les constantes ('ApiDoc' ou 'self').
		 *
		 * @param OpenApiField $field
		 *
		 * @return array<string, OpenApiConstant>
		 */
		public function fieldConstants(array $field, string $apiDoc): array {
			$key       = $this->naming->fieldKey($field['name']);
			$constants = [$key => $this->text('Champs')];

			if (!$field['list']) {
				$constants[$key . '_EXAMPLE'] = ['type' => 'mixed', 'value' => $this->exampleExpression($field['example'], $apiDoc), 'group' => 'Champs'];
			}

			if ($field['choices'] !== null) {
				$labels = array_map(static fn(string $choice): string => $choice . " => ''", $field['choices']);

				$constants[$key . '_CHOICES'] = ['type' => 'array', 'value' => '[' . implode(', ', $labels) . ']', 'group' => 'Champs'];
			}

			return $constants;
		}

		/**
		 * Constantes d'un champ qui n'existe que dans un DTO (ex. fichier d'un upload) : description et exemple à rédiger.
		 *
		 * @return array<string, OpenApiConstant>
		 */
		public function dtoOnlyConstants(string $propertyName, bool $list): array {
			return $this->fieldConstants(['name' => $propertyName, 'owner' => '', 'ownerFile' => '', 'shared' => false, 'promoted' => false, 'list' => $list, 'example' => null, 'choices' => null], 'ApiDoc');
		}

		/**
		 * Constantes communes de la classe partagée ApiDoc : exemples, erreurs de la passerelle Developer et de l'API,
		 * familles d'erreurs des opérations, phrases communes et phrase du rôle requis.
		 *
		 * @return array<string, OpenApiConstant>
		 */
		public function apiDocConstants(): array {
			$constants = [];
			$string    = static fn(string $value, string $group): array => ['type' => 'string', 'value' => $value, 'group' => $group];

			$examples = 'Exemples';
			$errors   = 'Erreurs (passerelle Developer et API), reprises à la fin des descriptions d\'opérations';
			$phrases  = 'Phrases communes, à concaténer aux descriptions';

			$constants['UUID_EXAMPLE']     = $string("'0199a3c2-7f1e-7c1a-9d3e-2b5f8a6c4d10'", $examples);
			$constants['DATETIME_EXAMPLE'] = $string("'2026-10-16T10:00:00+01:00'", $examples);
			$constants['DATE_EXAMPLE']     = $string("'2026-10-16'", $examples);
			$constants['IRI_PREFIX']       = $string($this->quote($this->config->openapiIriPrefix), $examples);

			$constants['ERROR_400']     = $string($this->quote('**400** requête mal formée : corps JSON illisible, IRI ou filtre invalide'), $errors);
			$constants['ERROR_401']     = $string($this->quote('**401** jeton absent, invalide, expiré ou révoqué, ou « Clé du portail invalide »'), $errors);
			$constants['ERROR_403']     = $string($this->quote('**403** rôle manquant pour cette opération'), $errors);
			$constants['ERROR_404']     = $string($this->quote('**404** élément introuvable'), $errors);
			$constants['ERROR_422']     = $string($this->quote('**422** contrainte non respectée (détail par champ dans `violations`)'), $errors);
			$constants['ERROR_429']     = $string($this->quote('**429** quota épuisé ou limite de requêtes par seconde atteinte'), $errors);
			$constants['ERRORS_READ']   = $string($this->errorList(['401', '403', '404', '429']), $errors);
			$constants['ERRORS_LIST']   = $string($this->errorList(['400', '401', '403', '429']), $errors);
			$constants['ERRORS_WRITE']  = $string($this->errorList(['400', '401', '403', '404', '422', '429']), $errors);
			$constants['ERRORS_TOGGLE'] = $string($this->errorList(['400', '401', '403', '404', '422', '429']), $errors);

			$constants['DOC_MERGE_PATCH'] = $string($this->quote('Modification partielle (`application/merge-patch+json`) : n\'envoyer que les champs à changer ; un champ absent ou à `null` n\'est pas modifié. '), $phrases);
			$constants['DOC_TOGGLE']      = $string($this->quote('Bascule des indicateurs booléens : n\'envoyer que ceux à changer. '), $phrases);
			$constants['DOC_TRASH']       = $string($this->quote('Corbeille (`itDeleted`) : seul l\'auteur de la mise à la corbeille peut la lever, et plus une fois l\'élément effacé. '), $phrases);
			$constants['DOC_ERASE']       = $string($this->quote('Effacement (`itErased`) : exige la corbeille au préalable, par son auteur ; seul un administrateur peut le lever. '), $phrases);
			$constants['DOC_STATUS']      = $string($this->quote('Statut de l\'élément ; les valeurs possibles et leur sens sont dans `x-enumDescriptions`. '), $phrases);
			$constants['ROLE_REQUIRED']   = $string('"\n\nRôle requis : "', $phrases);
			$constants['ROLE_ADMIN']      = $string($this->quote(' ; les jetons administrateur ont tous les droits.'), $phrases);

			return $constants;
		}

		/* ── Rendu et fusion des classes de textes ─── */

		/**
		 * Code complet d'une classe de textes (une <Entité>OpenApi ou ApiDoc).
		 *
		 * @param array<string, OpenApiConstant> $constants
		 * @param list<string>                   $uses FQCN à importer
		 *
		 * @throws \Twig\Error\Error
		 */
		public function renderClass(string $fqcn, string $fileDescription, string $classDoc, array $constants, array $uses): string {
			$namespace = substr($fqcn, 0, (int)strrpos($fqcn, '\\'));
			$uses      = array_values(array_unique(array_filter($uses, static fn(string $use): bool => substr($use, 0, (int)strrpos($use, '\\')) !== $namespace)));
			sort($uses);

			return $this->twig->render('openapi_constants.php.twig', [
				'file_description' => $fileDescription,
				'namespace'        => $namespace,
				'uses_block'       => implode("\n", array_map(static fn(string $use): string => "use {$use};", $uses)),
				'class_doc'        => $classDoc,
				'class_name'       => $this->namespaceResolver->getShortClassName($fqcn),
				'constants_block'  => implode("\n", $this->constantLines($constants, '    ', true)),
			]);
		}

		/**
		 * Ajoute à une classe de textes existante les seules constantes manquantes (et les imports qu'elles demandent),
		 * sans toucher au reste. L'indentation et la fin de ligne du fichier sont respectées.
		 *
		 * @param array<string, OpenApiConstant> $constants
		 * @param list<string>                   $uses FQCN qu'une constante ajoutée peut référencer
		 *
		 * @return array{string, list<string>}|null [nouvelle source, noms ajoutés], ou null si rien ne manque
		 */
		public function merge(string $source, array $constants, array $uses): array|null {
			preg_match_all('/\bconst\s+(?:[\\\\\w|?]+\s+)?([A-Za-z_]\w*)\s*=/', $source, $existing);
			$missing = array_diff_key($constants, array_flip($existing[1]));
			$end     = strrpos($source, '}');

			if ($missing === [] || $end === false) {
				return null;
			}

			$eol    = $this->editor->eol($source);
			$indent = preg_match('/^([ \t]+)(?:(?:public|private|protected|final)\s+)*const\b/m', $source, $m) === 1 ? $m[1] : $this->editor->indentUnit($source);
			$lines  = $this->constantLines($missing, $indent, false);

			$source = rtrim(substr($source, 0, $end)) . $eol . implode($eol, $lines) . $eol . substr($source, $end);

			/* Imports : seulement ceux dont le nom court apparaît dans une constante ajoutée. */
			$needed = array_values(array_filter($uses, function (string $use) use ($missing): bool {
				$short = $this->namespaceResolver->getShortClassName($use);

				foreach ($missing as $constant) {
					if (preg_match('/(?<![\\\\\w])' . preg_quote($short, '/') . '::/', $constant['value']) === 1) {
						return true;
					}
				}

				return false;
			}));

			return [$this->editor->addUses($source, $needed), array_keys($missing)];
		}

		/* ── Fichiers uniques du projet ─── */

		/**
		 * Décorateur de la spécification : groupes x-tagGroups par module (sous-espace des entités).
		 *
		 * @param list<string> $modules Modules connus à la génération (libellés de départ = nom du module)
		 *
		 * @throws \Twig\Error\Error
		 */
		public function renderDecorator(array $modules): string {
			sort($modules);

			return $this->twig->render('openapi_factory.php.twig', [
				'namespace'        => $this->config->openapiNamespace,
				'entity_namespace' => $this->config->entityNamespace,
				'module_labels'    => implode("\n", array_map(fn(string $module): string => '        ' . $this->quote($module) . ' => ' . $this->quote($module) . ',', $modules)),
			]);
		}

		/**
		 * Test garde-fou de la documentation (mode rapport : DOC_BLOCKING = false).
		 *
		 * @throws \Twig\Error\Error
		 */
		public function renderGuardTest(): string {
			$levels = count(explode('/', $this->config->guardTestDirectory)); /* tests/Architecture → racine à 2 niveaux */
			$source = trim($this->config->sourceDir, '/');

			return $this->twig->render('openapi_documentation_test.php.twig', [
				'namespace'        => $this->config->guardTestNamespace,
				'root_levels'      => $levels,
				'source_dir'       => $source,
				'root_namespace'   => $this->config->rootNamespace,
				'entity_namespace' => $this->config->entityNamespace,
				'dto_namespace'    => $this->config->dtoNamespace,
				'openapi_namespace' => $this->config->openapiNamespace,
				'shared_class'     => $this->config->openapiSharedClass,
			]);
		}

		/* ── Outils ─── */

		/**
		 * Expression de l'exemple d'un champ, ou null (à rédiger).
		 *
		 * @param array{kind: string, path?: string}|null $example
		 */
		private function exampleExpression(array|null $example, string $apiDoc): string {
			return match ($example['kind'] ?? null) {
				'uuid'     => "{$apiDoc}::UUID_EXAMPLE",
				'datetime' => "{$apiDoc}::DATETIME_EXAMPLE",
				'date'     => "{$apiDoc}::DATE_EXAMPLE",
				'bool'     => 'false',
				'iri'      => "{$apiDoc}::IRI_PREFIX . " . $this->quote($example['path'] ?? '/') . " . {$apiDoc}::UUID_EXAMPLE",
				default    => 'null',
			};
		}

		/**
		 * Liste d'erreurs en fin de description : paragraphe « Erreurs : … ; … . » formé des constantes ERROR_*.
		 *
		 * @param list<string> $codes
		 */
		private function errorList(array $codes): string {
			return '"\n\nErreurs : " . ' . implode(" . ' ; ' . ", array_map(static fn(string $code): string => "self::ERROR_{$code}", $codes)) . " . '.'";
		}

		/**
		 * Lignes de déclaration des constantes ; avec $grouped, un commentaire de groupe précède chaque groupe.
		 *
		 * @param array<string, OpenApiConstant> $constants
		 *
		 * @return list<string>
		 */
		private function constantLines(array $constants, string $indent, bool $grouped): array {
			$lines = [];
			$group = null;

			foreach ($constants as $name => $constant) {
				if ($grouped && $constant['group'] !== $group) {
					if ($group !== null) {
						$lines[] = '';
					}

					$lines[] = "{$indent}/* {$constant['group']} */";
					$group   = $constant['group'];
				}

				$lines[] = "{$indent}public const {$constant['type']} {$name} = {$constant['value']};";
			}

			return $lines;
		}

		/* Littéral PHP entre apostrophes. */
		public function quote(string $text): string {
			return "'" . str_replace(['\\', "'"], ['\\\\', "\\'"], $text) . "'";
		}
	}
