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
	 * Creation Date: 27/09/2026
	 *
	 * Description: Test de bout en bout du bundle : enregistrement dans un noyau Symfony, exécution de generate:resource
	 *              sur de vraies entités Doctrine d'un projet temporaire.
	 *              Scénarios : --with-provider --with-tests --sub-resources --with-mercure --graphql-filters,
	 *              --toggle-boolean, --detach-boolean, --only-resource, --force --reinit, --dry-run sur toutes les entités,
	 *              ainsi que les cas d'échec (argument absent hors terminal, entité inconnue, options incompatibles).
	 *              Chaque classe générée est chargée (syntaxe, imports, signatures des interfaces API Platform) et mise en
	 *              forme contrôlée ; chaque #[ApiResource] injecté est instancié avec les classes réelles d'API Platform.
	 *              SOCIOLINK_E2E_KEEP=1 conserve le projet généré pour inspection.
	 */

	declare(strict_types=1);

	namespace SocioLink\ApiResourceBundle\Tests\Functional;

	use ReflectionClass;
	use RecursiveIteratorIterator;
	use RecursiveDirectoryIterator;
	use libphonenumber\PhoneNumber;
	use libphonenumber\PhoneNumberUtil;
	use libphonenumber\PhoneNumberFormat;
	use PHPUnit\Framework\TestCase;
	use ApiPlatform\Metadata\ApiResource;
	use ApiPlatform\Metadata\QueryParameter;
	use ApiPlatform\OpenApi\Model\Operation as OpenApiOperation;
	use Symfony\Component\Filesystem\Filesystem;
	use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
	use Symfony\Component\Console\Command\Command;
	use Symfony\Bundle\FrameworkBundle\Console\Application;
	use Symfony\Component\Console\Tester\CommandTester;
	use Symfony\Component\Serializer\Normalizer\DenormalizerInterface;

	/**
	 * Enregistre le bundle dans un noyau Symfony, exécute `generate:resource` dans chaque mode sur un
	 * projet temporaire, puis vérifie que TOUT le code produit est utilisable :
	 *  - chaque DTO, Processor, Provider et test généré se charge (syntaxe, imports, signatures d'interfaces) ;
	 *  - chaque #[ApiResource] injecté s'instancie avec les classes réelles d'API Platform
	 *    (arguments nommés de QueryParameter, constructeurs des filtres…).
	 */
	final class GenerateResourceCommandTest extends TestCase {
		private static string $projectDir;

		private static string $rootNamespace;

		private static TestKernel $kernel;

		/** @var array<string, array{status: int, display: string}> Résultat de chaque scénario, par nom */
		private static array $runs = [];

		/* ── Préparation : projet temporaire, noyau, exécution des scénarios ─── */

		public static function setUpBeforeClass(): void {
			self::$rootNamespace = 'E2e' . bin2hex(random_bytes(4));
			self::$projectDir    = str_replace('\\', '/', sys_get_temp_dir()) . '/sociolink_e2e_' . bin2hex(random_bytes(4));

			/* Entités, énumérations et classes de support de l'application (contrat des catalogues, StatusParameter, RealmParameter). */
			foreach (['Entity', 'Enum', 'Filters', 'System', 'System/Filter'] as $dir) {
				foreach (glob(__DIR__ . "/Fixtures/{$dir}/*.php.dist") ?: [] as $fixture) {
					new Filesystem()->dumpFile(
						self::$projectDir . "/src/{$dir}/" . basename($fixture, '.dist'),
						str_replace('__NS__', self::$rootNamespace, (string)file_get_contents($fixture)),
					);
				}
			}

			/* Autoloading PSR-4 du projet temporaire : {racine}\Tests\ → tests/, {racine}\ → src/. */
			spl_autoload_register(static function (string $class): void {
				foreach ([self::$rootNamespace . '\\Tests\\' => '/tests/', self::$rootNamespace . '\\' => '/src/'] as $prefix => $dir) {
					if (str_starts_with($class, $prefix)) {
						$file = self::$projectDir . $dir . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';

						if (is_file($file)) {
							require $file;
						}

						return;
					}
				}
			});

			self::$kernel = new TestKernel(self::$projectDir, [
				'root_namespace' => self::$rootNamespace,
				'tests'          => ['namespace' => self::$rootNamespace . '\\Tests\\Functional'],
				'openapi'        => [
					'namespace'  => 'Docs\\Api',
					'iri_prefix' => '/e2e/api',
					'guard_test' => ['namespace' => self::$rootNamespace . '\\Tests\\Architecture'],
				],
				'copyright'      => ['holder' => 'Test SAS', 'author' => 'Équipe de test <test@example.org>'],
			]);
			self::$kernel->boot();

			/* Tag : sans --with-openapi, la génération est celle de la 2.2 (seul le bloc Copyright s'y ajoute). */
			self::$runs['article']  = self::runCommand(['entity' => 'Article', '--with-provider' => true, '--with-tests' => true, '--sub-resources' => true, '--with-mercure' => true, '--graphql-filters' => true, '--with-openapi' => true]);
			self::$runs['comment']  = self::runCommand(['entity' => 'Comment', '--toggle-boolean' => true, '--with-tests' => true, '--with-openapi' => true]);
			self::$runs['author']   = self::runCommand(['entity' => '\\' . self::$rootNamespace . '\\Entity\\Author', '--detach-boolean' => true, '--with-openapi' => true]);
			self::$runs['category'] = self::runCommand(['entity' => 'Category', '--only-resource' => true, '--with-openapi' => true]);
			self::$runs['tag']      = self::runCommand(['entity' => 'Tag']);
		}

		public static function tearDownAfterClass(): void {
			self::$kernel->shutdown();

			/* SOCIOLINK_E2E_KEEP=1 conserve le projet généré pour inspection. */
			if (getenv('SOCIOLINK_E2E_KEEP') === false) {
				new Filesystem()->remove(self::$projectDir);
			}
		}

		/**
		 * Exécute la commande dans le conteneur du noyau (entrée non interactive).
		 *
		 * @param array<string, mixed> $input
		 *
		 * @return array{status: int, display: string}
		 */
		private static function runCommand(array $input, string $command = 'generate:resource'): array {
			$tester = new CommandTester(new Application(self::$kernel)->find($command));
			$status = $tester->execute($input, ['interactive' => false]);

			return ['status' => $status, 'display' => $tester->getDisplay()];
		}

		private static function src(string $relative): string {
			return (string)file_get_contents(self::$projectDir . '/src/' . $relative);
		}

		/* ── Enregistrement du bundle ─── */

		public function testCommandIsRegisteredWithItsAliases(): void {
			$application = new Application(self::$kernel);

			$this->assertSame('generate:resource', $application->find('generate:resource')->getName());
			$this->assertSame('generate:resource', $application->find('sociolink:api-resource:generate')->getName());
		}

		public function testEveryScenarioSucceeds(): void {
			foreach (self::$runs as $name => $run) {
				$this->assertSame(Command::SUCCESS, $run['status'], "Scénario {$name} :\n{$run['display']}");
				$this->assertStringNotContainsString('[ERROR]', $run['display'], "Scénario {$name}");
			}
		}

		/* ── Tout le code généré est chargeable ─── */

		public function testEveryGeneratedClassLoads(): void {
			$loaded = 0;

			foreach (['src/DTO', 'src/State', 'src/Filters', 'src/Docs/Api', 'tests/Functional', 'tests/Architecture'] as $dir) {
				$iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(self::$projectDir . '/' . $dir, RecursiveDirectoryIterator::SKIP_DOTS));

				foreach ($iterator as $file) {
					$relative = substr(str_replace('\\', '/', $file->getPathname()), strlen(self::$projectDir) + 1);
					$class    = self::$rootNamespace . '\\' . str_replace('/', '\\', (string)preg_replace(['#^src/#', '#^tests/#', '#\.php$#'], ['', 'Tests/', ''], $relative));

					/* Le chargement vérifie la syntaxe, les imports et la compatibilité des signatures (ProcessorInterface…). */
					$this->assertTrue(class_exists($class) || interface_exists($class), "Classe générée non chargeable : {$class} ({$relative})");

					/* Mise en forme : ni double ligne vide, ni ligne vide avant une accolade fermante. */
					$code = (string)file_get_contents($file->getPathname());
					$this->assertStringNotContainsString("\n\n\n", $code, "Double ligne vide dans {$relative}");
					$this->assertDoesNotMatchRegularExpression('/\n\n[ ]*\}/', $code, "Ligne vide avant « } » dans {$relative}");
					$loaded++;
				}
			}

			$this->assertGreaterThanOrEqual(20, $loaded);
		}

		public function testEveryInjectedApiResourceInstantiatesWithApiPlatform(): void {
			$instantiated = 0;

			foreach (['Article', 'Comment', 'Author', 'Category'] as $entity) {
				/* L'entité modifiée est rechargée sous un autre espace de noms (la classe d'origine est déjà chargée). */
				$namespace = self::$rootNamespace . '\\Check';
				$source    = str_replace('namespace ' . self::$rootNamespace . '\\Entity;', "namespace {$namespace};", self::src("Entity/{$entity}.php"));
				$path      = self::$projectDir . "/var/check_{$entity}.php";

				file_put_contents($path, $source);
				require $path;

				foreach (new ReflectionClass("{$namespace}\\{$entity}")->getAttributes(ApiResource::class) as $attribute) {
					$resource = $attribute->newInstance();
					$this->assertInstanceOf(ApiResource::class, $resource);

					/*
					 * Les constantes OpenApi se résolvent (classes chargées) ; chaque opération porte son openapi (résumé à
					 * rédiger, description terminée par la phrase du rôle) et son security.
					 */
					foreach ($resource->getOperations() ?? [] as $operation) {
						$this->assertInstanceOf(OpenApiOperation::class, $operation->getOpenapi(), "{$entity} : une opération sans openapi");
						$this->assertSame('', $operation->getOpenapi()->getSummary());
						$this->assertStringEndsWith('les jetons administrateur ont tous les droits.', (string)$operation->getOpenapi()->getDescription());
						$this->assertStringStartsWith("is_granted('ROLE_SOCIOLINK_ADMIN') or is_granted('ROLE_" . strtoupper($entity) . '_', (string)$operation->getSecurity());
					}

					$instantiated++;
				}
			}

			/* Article, Author, Category : une ressource ; Comment : ressource principale + sous-ressource de Article. */
			$this->assertSame(5, $instantiated);
		}

		/* ── Contenu attendu ─── */

		public function testProviderIsWiredOnGet(): void {
			$this->assertStringContainsString('provider: ArticleProvider::class,', self::src('Entity/Article.php'));
			$this->assertStringContainsString('getSingleIdentifierFieldName()', self::src('State/Article/ArticleProvider.php'));
			$this->assertStringNotContainsString("'e.id = :id'", self::src('State/Article/ArticleProvider.php'));
			$this->assertStringContainsString("mercure: ['private' => true]", self::src('Entity/Article.php'));
		}

		public function testDtoCopiesOnlyValidationAttributesAndImportsTheirAliases(): void {
			$dto = self::src('DTO/Article/ArticleCreateDto.php');

			$this->assertStringContainsString('#[Assert\NotBlank]', $dto);
			$this->assertStringContainsString('#[Assert\Length(max: Article::TITLE_MAX)]', $dto);
			$this->assertStringContainsString('use Symfony\Component\Validator\Constraints as AssertPhone;', $dto);
			$this->assertStringNotContainsString('ORM\Column', $dto);
			$this->assertStringContainsString('public float|null $rating = null;', $dto);
			$this->assertStringContainsString('public string $price;', $dto);
			$this->assertStringContainsString('public string|null $reference = null;', $dto); /* guid : chaîne côté Doctrine */
		}

		public function testDtosCarryAnApiPropertyScaffoldOnEveryPropertyWithoutWithOpenapi(): void {
			/* Sans --with-openapi (Tag), chaque propriété de DTO reçoit #[ApiProperty(description: '')], comme en 2.2. */
			$create = self::src('DTO/Tag/TagCreateDto.php');
			$update = self::src('DTO/Tag/TagUpdateDto.php');

			$this->assertStringContainsString('use ApiPlatform\Metadata\ApiProperty;', $create);
			$this->assertStringContainsString("#[ApiProperty(description: '')]\n    public string \$label;", $create);
			$this->assertStringContainsString('use ApiPlatform\Metadata\ApiProperty;', $update);
			$this->assertStringContainsString("#[ApiProperty(description: '')]", $update);
		}

		public function testPhoneNumberTypeIsTypedAsPhoneNumberEverywhere(): void {
			/* Un DTO typé string ferait échouer le setter de l'entité (TypeError) : le DTO doit porter l'objet hydraté. */
			$create = self::src('DTO/Article/ArticleCreateDto.php');
			$update = self::src('DTO/Article/ArticleUpdateDto.php');

			$this->assertStringContainsString('use libphonenumber\PhoneNumber;', $create);
			$this->assertStringContainsString('public PhoneNumber $mobile;', $create);
			$this->assertStringContainsString('use libphonenumber\PhoneNumber;', $update);
			$this->assertStringContainsString('public PhoneNumber|null $mobile = null;', $update);

			$this->assertStringContainsString("'+33612345678'", (string)file_get_contents(self::$projectDir . '/tests/Functional/Article/ArticleApiTest.php'));
			$this->assertStringNotContainsString('phone_number', self::$runs['article']['display'], 'phone_number ne doit plus être signalé comme non reconnu.');
		}

		public function testStringFieldsGetAPartialFilterButCustomTypesStayExactInTheCatalogue(): void {
			$filters = self::src('Filters/ArticleFilters.php');

			$this->assertStringContainsString('final class ArticleFilters implements CollectionFiltersInterface', $filters);
			$this->assertStringContainsString("'title' => new QueryParameter(description: '', filter: new PartialSearchFilter(), property: 'title'),", $filters);
			$this->assertStringContainsString("'mobile' => new QueryParameter(description: '', filter: new ExactFilter(), property: 'mobile'),", $filters);
			$this->assertStringContainsString('use ApiPlatform\Doctrine\Orm\Filter\PartialSearchFilter;', $filters);
		}

		public function testFilterCataloguesCarryADescriptionScaffoldOnEveryQueryParameter(): void {
			/* Chaque QueryParameter généré porte description: '' : la description, en français, est à compléter
			 * d'après la feuille de route front. Le test d'architecture de l'API refuse une description vide.
			 * Les paramètres système status et realm (classes de l'application) en sont dispensés. */
			$filters = self::src('Filters/ArticleFilters.php');

			$this->assertStringContainsString("new QueryParameter(description: '', filter:", $filters);
			$this->assertStringNotContainsString('new QueryParameter(filter:', $filters);
			$this->assertMatchesRegularExpression("/new QueryParameter\(\s*\n\s*description: '',/", $filters);
			$this->assertStringContainsString("'status' => new StatusParameter(required: true),", $filters);
		}

		public function testStatusIsTheRequiredApplicationParameterEvenForAnEnum(): void {
			$filters = self::src('Filters/ArticleFilters.php');

			$this->assertStringContainsString("'status' => new StatusParameter(required: true),", $filters);
			$this->assertStringContainsString('use ' . self::$rootNamespace . '\\System\\Filter\\StatusParameter;', $filters);
			$this->assertStringNotContainsString("'status' => new QueryParameter", $filters);
			/* Le contrat est dans le même espace de noms que le catalogue : il n'est pas importé. */
			$this->assertStringNotContainsString('CollectionFiltersInterface;', self::src('Filters/CommentFilters.php'));
			$this->assertStringContainsString('implements CollectionFiltersInterface', self::src('Filters/CommentFilters.php'));
		}

		public function testRealmRelationIsTheRequiredApplicationParameter(): void {
			$filters = self::src('Filters/CategoryFilters.php');

			$this->assertStringContainsString("'realm' => new RealmParameter(required: true),", $filters);
			$this->assertStringContainsString('use ' . self::$rootNamespace . '\\System\\Filter\\RealmParameter;', $filters);
			$this->assertStringNotContainsString("'realm' => new QueryParameter", $filters);
		}

		public function testEntitiesReferenceTheirCatalogueAndDeclareNoParameters(): void {
			foreach (['Article', 'Comment', 'Author', 'Category'] as $entity) {
				$source = self::src("Entity/{$entity}.php");

				$this->assertStringNotContainsString('parameters: [', $source, $entity);
				/* --with-openapi réécrit les opérations complétées un argument par ligne : on contrôle le contenu, pas la mise en page. */
				$this->assertStringContainsString("extraProperties: ['collection_filters' => {$entity}Filters::class]", $source, $entity);
				$this->assertMatchesRegularExpression("/new QueryCollection\\([^;]*?paginationType: 'page',\\s*extraProperties: \\['collection_filters' => {$entity}Filters::class\\]/", $source, $entity);
				$this->assertStringContainsString('use ' . self::$rootNamespace . "\\Filters\\{$entity}Filters;", $source, $entity);
				$this->assertFileExists(self::$projectDir . "/src/Filters/{$entity}Filters.php", $entity);
			}
		}

		public function testEveryGeneratedCatalogueReturnsQueryParameters(): void {
			foreach (['Article', 'Comment', 'Author', 'Category'] as $entity) {
				$catalogue  = self::$rootNamespace . "\\Filters\\{$entity}Filters";
				$parameters = new $catalogue()->parameters();

				$this->assertNotEmpty($parameters, $entity);
				$this->assertArrayHasKey('order[:property]', $parameters, $entity);

				foreach ($parameters as $key => $parameter) {
					$this->assertIsString($key);
					$this->assertInstanceOf(QueryParameter::class, $parameter, "{$entity} : {$key}");
				}
			}

			$this->assertTrue(new (self::$rootNamespace . '\\Filters\\ArticleFilters')()->parameters()['status']->getRequired());
		}

		public function testCatalogueIsNotWrittenWhenTheEntityIsSkipped(): void {
			$catalogue = self::$projectDir . '/src/Filters/CategoryFilters.php';
			$backup    = (string)file_get_contents($catalogue);

			unlink($catalogue);
			$run = self::runCommand(['entity' => 'Category', '--only-resource' => true]);

			try {
				$this->assertSame(Command::SUCCESS, $run['status'], $run['display']);
				$this->assertFileDoesNotExist($catalogue, 'Ressource déjà présente sans --force : aucun catalogue orphelin ne doit être écrit.');
			}
			finally {
				file_put_contents($catalogue, $backup);
			}
		}

		public function testPhoneNumberPayloadIsDenormalizedIntoTheGeneratedDtos(): void {
			/* Serializer réel + normaliseur d'odolbeau/phone-number-bundle : la chaîne JSON devient un PhoneNumber. */
			$serializer = self::$kernel->getContainer()->get('test.serializer');
			$this->assertInstanceOf(DenormalizerInterface::class, $serializer);

			foreach (['ArticleCreateDto', 'ArticleUpdateDto'] as $dto) {
				$class = self::$rootNamespace . "\\DTO\\Article\\{$dto}";
				$data  = $serializer->denormalize(['mobile' => '+33612345678'], $class);

				$this->assertInstanceOf(PhoneNumber::class, $data->mobile, $dto);
				$this->assertSame('+33612345678', PhoneNumberUtil::getInstance()->format($data->mobile, PhoneNumberFormat::E164), $dto);
			}
		}

		public function testUpdateDtoAcceptsOmittedFields(): void {
			$dto = self::src('DTO/Author/AuthorUpdateDto.php');

			/* PATCH partiel : null = « non envoyé », NotBlank ne doit donc pas rejeter null. */
			$this->assertStringContainsString('#[Assert\NotBlank(allowNull: true)]', $dto);
			$this->assertStringNotContainsString("#[Assert\\NotBlank]\n", $dto);
		}

		public function testUploadEndpointKeepsTheImageConstraintAndTheRealSetter(): void {
			$this->assertStringContainsString("#[Assert\Image(maxSize: '2M')]", self::src('DTO/Article/ArticleUploadImageDto.php'));
			$this->assertStringContainsString('$data->setImageFile($file);', self::src('State/Article/ArticleUploadImageProcessor.php'));
		}

		public function testGeneratedTestUsesAllowedEnumValues(): void {
			$test = (string)file_get_contents(self::$projectDir . '/tests/Functional/Article/ArticleApiTest.php');

			/* status est un champ système (absent du POST), mais il est obligatoire sur la collection : valeur autorisée de l'énumération. */
			$this->assertStringContainsString("request('GET', '/api/articles', ['query' => ['status' => 'draft']]);", $test);
			$this->assertStringContainsString("['query' => array_merge(['status' => 'draft'], \$query)]", $test);
			$this->assertStringContainsString("'price' => '1.50',", $test);
		}

		public function testGeneratedCodeIsIndented(): void {
			$this->assertStringContainsString("\n    public function process(", self::src('State/Article/ArticleCreateProcessor.php'));
			$this->assertStringContainsString("\n        if (\$data->itDeleted !== null) {", self::src('State/Comment/CommentToggleProcessor.php'));
		}

		public function testDetachBooleanWiresOneEndpointPerBoolean(): void {
			$author = self::src('Entity/Author.php');

			$this->assertStringContainsString("uriTemplate: '/authors/{id}/toggle-it-deleted'", $author);
			$this->assertStringContainsString('processor: AuthorActiveProcessor::class', $author);
			$this->assertStringContainsString('/authors/{id}/toggle-it-deleted.', self::src('DTO/Author/AuthorItDeletedDto.php'));
		}

		public function testOnlyResourceGeneratesNoArtifact(): void {
			$this->assertDirectoryDoesNotExist(self::$projectDir . '/src/DTO/Category');
			$this->assertStringContainsString('openapi: new OpenApiOperation(summary: CategoryOpenApi::CREATE_SUMMARY', self::src('Entity/Category.php'));
			$this->assertStringNotContainsString('CreateDto', self::src('Entity/Category.php'));
		}

		public function testUnrecognizedDoctrineTypeIsReportedAsAWarning(): void {
			$this->assertSame(Command::SUCCESS, self::$runs['comment']['status']);
			$this->assertStringContainsString('[WARNING] Types Doctrine non reconnus', self::$runs['comment']['display']);
			$this->assertStringContainsString('binary', self::$runs['comment']['display']);
		}

		/* ── Bloc Copyright ─── */

		public function testEveryGeneratedFileCarriesTheConfiguredCopyrightBlock(): void {
			$year = date('Y');

			/* ApiDoc n'y figure pas : elle existait déjà (fixture du projet) et n'est jamais réécrite, seulement complétée. */
			foreach (['DTO/Tag/TagCreateDto.php', 'State/Article/ArticleCreateProcessor.php', 'Filters/ArticleFilters.php', 'Docs/Api/ArticleOpenApi.php', 'Docs/Api/OpenApiFactory.php'] as $relative) {
				$code = self::src($relative);

				$this->assertStringStartsWith("<?php\n\n\t/*\n\t * Copyright (c) {$year}, Test SAS.\n\t * All rights reserved.\n", $code, $relative);
				$this->assertStringContainsString("\t * Author: Équipe de test <test@example.org>\n\t * Creation Date: ", $code, $relative);
				$this->assertMatchesRegularExpression('#\t \* Description: \S.+\n\t \*/\n\ndeclare\(strict_types=1\);#', $code, $relative);
			}

			$this->assertStringContainsString('Description: DTO de création de la ressource Tag', self::src('DTO/Tag/TagCreateDto.php'));
			$this->assertStringNotContainsString('Bloc Copyright non écrit', self::$runs['tag']['display']);
		}

		public function testCopyrightHolderOptionOverridesTheConfiguration(): void {
			$run = self::runCommand(['entity' => 'Tag', '--force' => true, '--preview' => true, '--copyright-holder' => 'Injobyte SAS']);

			$this->assertSame(Command::SUCCESS, $run['status'], $run['display']);
			$this->assertStringContainsString('Copyright (c) ' . date('Y') . ', Injobyte SAS.', $run['display']);
			$this->assertStringNotContainsString('Test SAS', $run['display']);
		}

		/* ── Sans --with-openapi : la génération de la 2.2 ─── */

		public function testWithoutWithOpenapiNothingOpenApiIsGenerated(): void {
			$tag = self::src('Entity/Tag.php');

			$this->assertSame(Command::SUCCESS, self::$runs['tag']['status'], self::$runs['tag']['display']);
			$this->assertFileDoesNotExist(self::$projectDir . '/src/Docs/Api/TagOpenApi.php');
			$this->assertStringContainsString('new Get(), new GetCollection(', $tag);
			$this->assertStringNotContainsString('OpenApi', $tag);
			$this->assertStringNotContainsString('security:', $tag);
			$this->assertStringNotContainsString('description:', $tag);
			$this->assertStringNotContainsString('OpenApi :', self::$runs['tag']['display']);
		}

		/* ── --with-openapi ─── */

		public function testEachEntityGetsATextClassWithEmptyTextsForEveryReferencedConstant(): void {
			foreach (['Article', 'Comment', 'Author', 'Category'] as $entity) {
				$code = self::src("Docs/Api/{$entity}OpenApi.php");

				$this->assertStringContainsString('namespace ' . self::$rootNamespace . "\\Docs\\Api;\n", $code, $entity);
				$this->assertStringContainsString("final class {$entity}OpenApi\n{", $code, $entity);
				$this->assertStringContainsString("public const string RESOURCE_DESC = '';", $code, $entity);
				$this->assertStringContainsString("description: {$entity}OpenApi::RESOURCE_DESC,", self::src("Entity/{$entity}.php"), $entity);
				$this->assertStringContainsString('use ' . self::$rootNamespace . "\\Docs\\Api\\{$entity}OpenApi;", self::src("Entity/{$entity}.php"), $entity);
			}

			$comment = self::src('Docs/Api/CommentOpenApi.php');
			$author  = self::src('Docs/Api/AuthorOpenApi.php');

			/* Comment : --toggle-boolean (TOGGLE) et liste de la sous-ressource d'Article, dans la classe de l'enfant. */
			$this->assertStringContainsString("public const string TOGGLE_SUMMARY = '';", $comment);
			$this->assertStringContainsString("public const string LIST_BY_ARTICLE_DESC = '';", $comment);
			/* Author : --detach-boolean, une paire par booléen, pas de TOGGLE. */
			$this->assertStringContainsString("public const string ACTIVE_SUMMARY = '';", $author);
			$this->assertStringContainsString("public const string IT_DELETED_DESC = '';", $author);
			$this->assertStringNotContainsString('TOGGLE_', $author);
		}

		public function testOperationsCarryOpenapiSecurityAndTheRoleSentence(): void {
			$article = self::src('Entity/Article.php');

			$this->assertStringContainsString("security: \"is_granted('ROLE_SOCIOLINK_ADMIN') or is_granted('ROLE_ARTICLE_READ')\"", $article);
			$this->assertStringContainsString("security: \"is_granted('ROLE_SOCIOLINK_ADMIN') or is_granted('ROLE_ARTICLE_WRITE')\"", $article);
			$this->assertStringContainsString("description: ArticleOpenApi::CREATE_DESC . ApiDoc::ERRORS_WRITE . ApiDoc::ROLE_REQUIRED . '`ROLE_ARTICLE_WRITE`' . ApiDoc::ROLE_ADMIN", $article);
			/* GraphQL : security seulement (pas d'openapi). */
			$this->assertMatchesRegularExpression("/new Query\\(\\s*security: \"is_granted\\('ROLE_SOCIOLINK_ADMIN'\\) or is_granted\\('ROLE_ARTICLE_READ'\\)\",\\s*\\)/", $article);
			/* Un argument par ligne, uriTemplate d'abord. */
			$this->assertMatchesRegularExpression("/new Patch\\(\\n\\s+uriTemplate: '\\/comments\\/\\{id\\}\\/toggle',\\n\\s+openapi: new OpenApiOperation\\(summary: CommentOpenApi::TOGGLE_SUMMARY/", self::src('Entity/Comment.php'));
		}

		public function testDtoPropertiesShareTheFieldTextAndRequiredFollowsTheConstraints(): void {
			$create = self::src('DTO/Article/ArticleCreateDto.php');
			$update = self::src('DTO/Article/ArticleUpdateDto.php');

			$this->assertStringContainsString('#[ApiProperty(description: ArticleOpenApi::FIELD_TITLE, example: ArticleOpenApi::FIELD_TITLE_EXAMPLE, required: true)]', $create);
			$this->assertStringContainsString('#[ApiProperty(description: ArticleOpenApi::FIELD_TITLE, example: ArticleOpenApi::FIELD_TITLE_EXAMPLE)]', $update, 'PATCH partiel : rien n\'est obligatoire.');
			$this->assertStringNotContainsString("#[ApiProperty(description: '')]", $create);
			$this->assertStringNotContainsString('Une description vide est refusée', $create, 'La docblock ne décrit plus l\'échafaudage vide.');
			$this->assertStringContainsString('use ' . self::$rootNamespace . '\\Docs\\Api\\ArticleOpenApi;', $create);
			$this->assertStringContainsString("public const string FIELD_TITLE = '';", self::src('Docs/Api/ArticleOpenApi.php'));
		}

		public function testSharedApiDocIsCompletedWithoutTouchingItsExistingConstants(): void {
			$apiDoc = self::src('System/ApiDoc.php');

			$this->assertStringContainsString("public const string ERRORS_READ   = '[erreurs lecture]';", $apiDoc, 'Une constante existante ne change jamais.');
			$this->assertSame(1, substr_count($apiDoc, 'const string ERRORS_READ'));
			$this->assertStringContainsString('public const string ROLE_REQUIRED = "\n\nRôle requis : ";', $apiDoc);
			$this->assertStringContainsString("public const string IRI_PREFIX = '/e2e/api';", $apiDoc);
			$this->assertStringContainsString('public const string ERROR_401 = ', $apiDoc);

			/* La description assemblée reprend l'erreur existante (texte du projet) et la phrase du rôle. */
			$class = self::$rootNamespace . '\\System\\ApiDoc';
			$this->assertSame("\n\nRôle requis : ", constant("{$class}::ROLE_REQUIRED"));
		}

		public function testWithOpenapiDocumentsEntityFieldsAndSharedTraitFieldsOnce(): void {
			$run = self::runCommand(['entity' => 'Tag', '--with-openapi' => true]);
			$tag = self::src('Entity/Tag.php');

			$this->assertSame(Command::SUCCESS, $run['status'], $run['display']);
			/* Ressource déjà générée (sans --force) : complétée en place. */
			$this->assertStringContainsString('description: TagOpenApi::RESOURCE_DESC,', $tag);
			$this->assertStringContainsString("#[ApiProperty(description: TagOpenApi::FIELD_LABEL, example: TagOpenApi::FIELD_LABEL_EXAMPLE)]\n    private string \$label", $tag);
			/* Le champ du trait est documenté sur la propriété du trait, une seule fois, avec les libellés de sa liste fermée. */
			$trait = self::src('System/SharedStatusTrait.php');
			$this->assertStringContainsString("#[ApiProperty(description: ApiDoc::FIELD_STATE, example: ApiDoc::FIELD_STATE_EXAMPLE, openapiContext: ['x-enumDescriptions' => ApiDoc::FIELD_STATE_CHOICES])]", $trait);
			$this->assertStringNotContainsString('FIELD_STATE', $tag);
			$this->assertStringContainsString('public const array FIELD_STATE_CHOICES = [\\' . self::$rootNamespace . "\\System\\ApiStatus::ACTIVE => '', \\" . self::$rootNamespace . "\\System\\ApiStatus::ARCHIVED => ''];", self::src('System/ApiDoc.php'));
			$this->assertStringContainsString('fichier(s) existant(s) complété(s)', $run['display']);
		}

		public function testRerunningWithOpenapiChangesNothingAndKeepsWrittenTexts(): void {
			$path = self::$projectDir . '/src/Docs/Api/AuthorOpenApi.php';
			file_put_contents($path, str_replace("GET_SUMMARY = '';", "GET_SUMMARY = 'Lit un auteur (texte rédigé)';", (string)file_get_contents($path)));

			$before = $this->snapshot();
			$run    = self::runCommand(['entity' => 'Author', '--detach-boolean' => true, '--with-openapi' => true]);

			$this->assertSame(Command::SUCCESS, $run['status'], $run['display']);
			$this->assertSame($before, $this->snapshot(), 'Une seconde passe ne modifie aucun fichier.');
			$this->assertStringContainsString("'Lit un auteur (texte rédigé)'", (string)file_get_contents($path));
		}

		public function testDecoratorAndGuardTestAreCreatedOnceAndNeverRewritten(): void {
			$decorator = self::$projectDir . '/src/Docs/Api/OpenApiFactory.php';
			$guard     = self::$projectDir . '/tests/Architecture/OpenApiDocumentationTest.php';

			$this->assertStringContainsString("#[AsDecorator(decorates: 'api_platform.openapi.factory')]", (string)file_get_contents($decorator));
			$this->assertStringContainsString("withExtensionProperty('x-tagGroups'", (string)file_get_contents($decorator));
			$this->assertStringContainsString('public const bool DOC_BLOCKING = false;', (string)file_get_contents($guard));
			$this->assertStringContainsString("public const string DOC_REPORT = 'var/openapi-documentation-report.txt';", (string)file_get_contents($guard));

			file_put_contents($decorator, (string)file_get_contents($decorator) . "\n// modifié à la main\n");
			file_put_contents($guard, str_replace('DOC_BLOCKING = false', 'DOC_BLOCKING = true', (string)file_get_contents($guard)));

			self::runCommand(['entity' => 'Category', '--only-resource' => true, '--with-openapi' => true]);

			$this->assertStringEndsWith("// modifié à la main\n", (string)file_get_contents($decorator));
			$this->assertStringContainsString('DOC_BLOCKING = true', (string)file_get_contents($guard));
		}

		public function testHandWrittenSecurityIsKeptAndItsRoleIsCited(): void {
			$path = self::$projectDir . '/src/Entity/Category.php';
			$code = (string)file_get_contents($path);

			/* On remplace l'opération Get générée par une opération écrite à la main, avec son propre security. */
			$code = (string)preg_replace('/new Get\((?:[^()]|\((?:[^()]|\((?:[^()]|\([^()]*\))*\))*\))*\)/s', "new Get(security: \"is_granted('ROLE_CATEGORY_CUSTOM')\")", $code, 1);
			file_put_contents($path, $code);

			$run  = self::runCommand(['entity' => 'Category', '--only-resource' => true, '--with-openapi' => true]);
			$code = (string)file_get_contents($path);

			$this->assertSame(Command::SUCCESS, $run['status'], $run['display']);
			$this->assertSame(1, substr_count($code, "is_granted('ROLE_CATEGORY_CUSTOM')"), 'Le security écrit à la main est conservé et non dupliqué.');
			$this->assertStringContainsString("description: CategoryOpenApi::GET_DESC . ApiDoc::ERRORS_READ . ApiDoc::ROLE_REQUIRED . '`ROLE_CATEGORY_CUSTOM`' . ApiDoc::ROLE_ADMIN", $code);
		}

		/* ── Modes sans écriture et erreurs ─── */

		public function testDryRunWritesNothing(): void {
			$before = $this->snapshot();
			$run    = self::runCommand(['entity' => '*', '--dry-run' => true, '--force' => true, '--with-tests' => true, '--with-openapi' => true]);

			$this->assertSame(Command::SUCCESS, $run['status'], $run['display']);
			$this->assertSame($before, $this->snapshot());
		}

		public function testReinitOnlyRemovesTheTargetedEntityDirectories(): void {
			$handWritten = self::$projectDir . '/src/State/Article/ArticleCustomProvider.php';
			file_put_contents($handWritten, "<?php\n");

			$run = self::runCommand(['entity' => 'Author', '--force' => true, '--reinit' => true, '--detach-boolean' => true]);

			$this->assertSame(Command::SUCCESS, $run['status'], $run['display']);
			$this->assertFileExists($handWritten, 'Les dossiers des autres entités ne doivent pas être touchés.');
			$this->assertFileExists(self::$projectDir . '/src/DTO/Author/AuthorActiveDto.php');
			$this->assertFileExists(self::$projectDir . '/src/Docs/Api/AuthorOpenApi.php', '--reinit ne supprime pas les classes OpenApi (textes écrits à la main).');

			unlink($handWritten);
		}

		public function testMissingEntityArgumentWithoutTerminalFails(): void {
			$run = self::runCommand([]);

			$this->assertSame(Command::FAILURE, $run['status']);
			$this->assertStringContainsString('Aucune entité indiquée', $run['display']);
		}

		public function testUnknownEntityFails(): void {
			$this->assertSame(Command::FAILURE, self::runCommand(['entity' => 'Nope'])['status']);
		}

		public function testIncompatibleOptionsFail(): void {
			$this->assertSame(Command::FAILURE, self::runCommand(['entity' => 'Article', '--toggle-boolean' => true, '--detach-boolean' => true])['status']);
		}

		/**
		 * Empreinte de tous les fichiers du projet (hors var/).
		 *
		 * @return array<string, string>
		 */
		private function snapshot(): array {
			$hashes = [];

			foreach (['src', 'tests'] as $dir) {
				foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(self::$projectDir . '/' . $dir, RecursiveDirectoryIterator::SKIP_DOTS)) as $file) {
					$hashes[$file->getPathname()] = (string)md5_file($file->getPathname());
				}
			}

			ksort($hashes);

			return $hashes;
		}
	}
