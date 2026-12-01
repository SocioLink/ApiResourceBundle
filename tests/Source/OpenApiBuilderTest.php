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
	 * Description: Tests unitaires du constructeur des classes de textes OpenApi (OpenApiBuilder) : constantes d'un champ
	 *              (texte vide, exemple déduit ou null, pas d'exemple pour une liste, libellés d'une liste fermée), constantes
	 *              d'ApiDoc (préfixe d'IRI, familles d'erreurs, phrase du rôle), rendu d'une classe neuve et fusion d'une
	 *              classe existante (seules les constantes manquantes sont ajoutées, avec leurs imports, fins de ligne gardées).
	 */

	declare(strict_types=1);

	namespace SocioLink\ApiResourceBundle\Tests\Source;

	use PHPUnit\Framework\TestCase;
	use SocioLink\ApiResourceBundle\Source\OpenApiNaming;
	use SocioLink\ApiResourceBundle\Source\OpenApiBuilder;
	use SocioLink\ApiResourceBundle\Source\GeneratorConfig;
	use SocioLink\ApiResourceBundle\Source\PhpSourceEditor;
	use SocioLink\ApiResourceBundle\Source\NamespaceResolver;
	use SocioLink\ApiResourceBundle\Twig\TwigEnvironmentFactory;

	/**
	 * Vérifie les constantes produites, le rendu d'une classe et la fusion sans écrasement.
	 */
	final class OpenApiBuilderTest extends TestCase {
		private function builder(): OpenApiBuilder {
			$config = new GeneratorConfig('/tmp/project', openapiIriPrefix: '/profile/api/');

			return new OpenApiBuilder(new NamespaceResolver($config), new OpenApiNaming(), $config, new PhpSourceEditor(), TwigEnvironmentFactory::create(dirname(__DIR__, 2) . '/templates', $config));
		}

		/**
		 * @param array<string, mixed> $overrides
		 *
		 * @return array{name: string, owner: string, ownerFile: string, shared: bool, promoted: bool, list: bool, example: array{kind: string, path?: string}|null, choices: list<string>|null}
		 */
		private function field(array $overrides): array {
			return $overrides + ['name' => 'label', 'owner' => 'App\Entity\Tag', 'ownerFile' => '', 'shared' => false, 'promoted' => false, 'list' => false, 'example' => null, 'choices' => null];
		}

		public function testFieldConstants(): void {
			$builder = $this->builder();

			$this->assertSame(
				['FIELD_LABEL' => "''", 'FIELD_LABEL_EXAMPLE' => 'null'],
				array_map(static fn(array $c): string => $c['value'], $builder->fieldConstants($this->field([]), 'ApiDoc')),
			);
			$this->assertSame(['FIELD_TAGS'], array_keys($builder->fieldConstants($this->field(['name' => 'tags', 'list' => true]), 'ApiDoc')), 'Pas d\'exemple pour une liste.');
			$this->assertSame('ApiDoc::IRI_PREFIX . \'/config/genders/\' . ApiDoc::UUID_EXAMPLE', $builder->fieldConstants($this->field(['example' => ['kind' => 'iri', 'path' => '/config/genders/']]), 'ApiDoc')['FIELD_LABEL_EXAMPLE']['value']);
			$this->assertSame('self::DATETIME_EXAMPLE', $builder->fieldConstants($this->field(['example' => ['kind' => 'datetime']]), 'self')['FIELD_LABEL_EXAMPLE']['value']);

			$choices = $builder->fieldConstants($this->field(['choices' => ['\App\System\Core::STATUS_ACTIVATE', "'x'"]]), 'ApiDoc')['FIELD_LABEL_CHOICES'];
			$this->assertSame(['type' => 'array', 'value' => "[\\App\\System\\Core::STATUS_ACTIVATE => '', 'x' => '']", 'group' => 'Champs'], $choices);
		}

		public function testApiDocConstants(): void {
			$constants = $this->builder()->apiDocConstants();

			$this->assertSame("'/profile/api'", $constants['IRI_PREFIX']['value']);
			$this->assertSame("\"\\n\\nErreurs : \" . self::ERROR_401 . ' ; ' . self::ERROR_403 . ' ; ' . self::ERROR_404 . ' ; ' . self::ERROR_429 . '.'", $constants['ERRORS_READ']['value']);
			$this->assertSame("' ; les jetons administrateur ont tous les droits.'", $constants['ROLE_ADMIN']['value']);
		}

		public function testRenderedClassIsValidPhpAndGroupsItsConstants(): void {
			$builder = $this->builder();
			$code    = $builder->renderClass('App\OpenApi\Config\GenderOpenApi', 'Textes de Gender', 'Textes OpenAPI de Gender.', [
				'RESOURCE_DESC'       => $builder->text('Ressource'),
				'GET_SUMMARY'         => $builder->text('Opérations'),
				'FIELD_ID_EXAMPLE'    => ['type' => 'mixed', 'value' => 'ApiDoc::UUID_EXAMPLE', 'group' => 'Champs'],
			], ['App\System\ApiDoc']);

			$this->assertStringStartsWith("<?php\n\ndeclare(strict_types=1);\n\nnamespace App\\OpenApi\\Config;\n\nuse App\\System\\ApiDoc;\n\n/**\n * Textes OpenAPI de Gender.", $code, 'Sans titulaire configuré : pas de bloc Copyright.');
			$this->assertStringContainsString("    /* Ressource */\n    public const string RESOURCE_DESC = '';\n\n    /* Opérations */\n", $code);
			$this->assertStringContainsString('public const mixed FIELD_ID_EXAMPLE = ApiDoc::UUID_EXAMPLE;', $code);
			$this->assertStringEndsWith(";\n}\n", $code);
		}

		public function testMergeAddsOnlyMissingConstantsAndTheirImportsKeepingLineEndings(): void {
			$builder  = $this->builder();
			$existing = "<?php\r\n\r\nnamespace App\\OpenApi;\r\n\r\nfinal class TagOpenApi\r\n{\r\n\tpublic const string GET_SUMMARY = 'Lit un tag (rédigé)';\r\n}\r\n";

			[$merged, $added] = $builder->merge($existing, [
				'GET_SUMMARY'         => $builder->text('Opérations'),
				'FIELD_ID'            => $builder->text('Champs'),
				'FIELD_ID_EXAMPLE'    => ['type' => 'mixed', 'value' => 'ApiDoc::UUID_EXAMPLE', 'group' => 'Champs'],
			], ['App\System\ApiDoc']) ?? ['', []];

			$this->assertSame(['FIELD_ID', 'FIELD_ID_EXAMPLE'], $added);
			$this->assertStringContainsString("\tpublic const string GET_SUMMARY = 'Lit un tag (rédigé)';\r\n\tpublic const string FIELD_ID = '';\r\n\tpublic const mixed FIELD_ID_EXAMPLE = ApiDoc::UUID_EXAMPLE;\r\n}", $merged);
			$this->assertStringContainsString("namespace App\\OpenApi;\r\n\r\nuse App\\System\\ApiDoc;", $merged);
			$this->assertSame(0, preg_match('/(?<!\r)\n/', $merged), 'Les fins de ligne CRLF du fichier sont gardées.');

			$this->assertNull($builder->merge($merged, ['GET_SUMMARY' => $builder->text('Opérations')], []), 'Rien ne manque : aucune réécriture.');
		}
	}
