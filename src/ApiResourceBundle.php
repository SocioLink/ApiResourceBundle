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
	 * Creation Date: 21/09/2026
	 *
	 * Description: Point d'entrée du bundle Symfony SocioLink\ApiResourceBundle, outil de DÉVELOPPEMENT qui génère les
	 *              ressources API Platform (DTOs, State Processors et Providers, paramètres #[QueryParameter], tests
	 *              fonctionnels) à partir des entités Doctrine.
	 *              Déclare l'arbre de configuration `sociolink_api_resource` (espaces de noms et dossiers du projet,
	 *              dossier et espace de noms des tests, rôle d'administration, champs système des DTOs, booléens
	 *              soft-delete/soft-erase, réglages des filtres, documentation OpenApi de --with-openapi, bloc Copyright,
	 *              dossier de surcharge des gabarits) ; toutes les clés sont
	 *              optionnelles et reproduisent par défaut les conventions d'une application Symfony standard (App\ dans
	 *              src/).
	 *              loadExtension() transforme cette configuration en service GeneratorConfig puis importe
	 *              config/services.php. Enregistré uniquement pour les environnements dev et test : le code généré ne
	 *              référence jamais le bundle.
	 */

	declare(strict_types=1);

	namespace SocioLink\ApiResourceBundle;

	use Symfony\Component\HttpKernel\Bundle\AbstractBundle;
	use SocioLink\ApiResourceBundle\Source\GeneratorConfig;
	use Symfony\Component\DependencyInjection\ContainerBuilder;
	use Symfony\Component\Config\Definition\Builder\TreeBuilder;
	use Symfony\Component\Config\Definition\Builder\ArrayNodeDefinition;
	use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
	use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

	/**
	 * Bundle de génération des ressources API Platform (commande `generate:resource`).
	 *
	 * Outil de DÉVELOPPEMENT : installé avec `composer require --dev` et enregistré uniquement pour
	 * les environnements `dev` et `test` dans `config/bundles.php` :
	 *
	 *     SocioLink\ApiResourceBundle\ApiResourceBundle::class => ['dev' => true, 'test' => true],
	 *
	 * Le code généré ne référence jamais le bundle : il ne dépend que d'API Platform, de Doctrine et
	 * de Symfony, et fonctionne donc en production sans le bundle.
	 *
	 * Configuration (fichier `config/packages/dev/sociolink_api_resource.yaml`) : toutes les clés
	 * sont optionnelles, les valeurs par défaut correspondent à une application Symfony standard
	 * (`App\` dans `src/`).
	 */
	final class ApiResourceBundle extends AbstractBundle {
		/** Alias de l'extension : nom de la racine de configuration. */
		protected string $extensionAlias = 'sociolink_api_resource';

		/* ── Arbre de configuration ─── */

		/*
		 * Déclare les clés de configuration `sociolink_api_resource`.
		 *
		 * Les espaces de noms `entity_namespace`, `dto_namespace`, `state_namespace` et `filters.*` sont relatifs à
		 * `root_namespace` ; `tests.namespace` est absolu.
		 */
		public function configure(DefinitionConfigurator $definition): void {
			/** @var ArrayNodeDefinition<TreeBuilder<'array'>> $root Typé NodeDefinition par Symfony 7.4.0. */
			$root = $definition->rootNode();
			$root->children()
			     ->scalarNode('root_namespace')->defaultValue('App')->cannotBeEmpty()->info('Racine PSR-4 du projet.')->end()
			     ->scalarNode('source_dir')->defaultValue('src')->cannotBeEmpty()->info('Dossier des sources, relatif au projet.')->end()
			     ->scalarNode('entity_namespace')->defaultValue('Entity')->cannotBeEmpty()->info('Espace de noms des entités, relatif à root_namespace.')->end()
			     ->scalarNode('dto_namespace')->defaultValue('DTO')->cannotBeEmpty()->info('Espace de noms des DTOs générés, relatif à root_namespace.')->end()
			     ->scalarNode('state_namespace')->defaultValue('State')->cannotBeEmpty()->info('Espace de noms des Processors/Providers générés, relatif à root_namespace.')->end()
			     ->arrayNode('tests')
			     ->addDefaultsIfNotSet()
			     ->children()
			     ->scalarNode('namespace')->defaultValue('App\\Tests\\Functional')->cannotBeEmpty()->info('Espace de noms absolu des tests générés.')->end()
			     ->scalarNode('directory')->defaultValue('tests/Functional')->cannotBeEmpty()->info('Dossier des tests générés, relatif au projet.')->end()
			     ->end()
			     ->end()
			     ->scalarNode('admin_role')->defaultValue('ROLE_ADMIN')->cannotBeEmpty()->info('Rôle requis pour lever un soft-erase (itErased).')->end()
			     ->arrayNode('system_fields')
			     ->info('Champs exclus du CreateDto.')
			     ->scalarPrototype()->end()
			     ->defaultValue(GeneratorConfig::DEFAULT_SYSTEM_FIELDS)
			     ->end()
			     ->arrayNode('update_system_fields')
			     ->info('Champs exclus de l\'UpdateDto.')
			     ->scalarPrototype()->end()
			     ->defaultValue(GeneratorConfig::DEFAULT_UPDATE_SYSTEM_FIELDS)
			     ->end()
			     ->arrayNode('boolean_special_fields')
			     ->info('Booléens à logique soft-delete/soft-erase (restauration contrôlée par l\'auteur ou l\'admin).')
			     ->scalarPrototype()->end()
			     ->defaultValue(GeneratorConfig::DEFAULT_BOOLEAN_SPECIAL_FIELDS)
			     ->end()
			     ->arrayNode('custom_types')
			     ->info('Types Doctrine personnalisés → classe PHP hydratée (phone_number → libphonenumber\PhoneNumber est prédéfini).')
			     ->useAttributeAsKey('type')
			     ->scalarPrototype()->cannotBeEmpty()->end()
			     ->defaultValue([])
			     ->end()
			     ->arrayNode('filters')
			     ->addDefaultsIfNotSet()
			     ->children()
			     ->arrayNode('excluded_fields')->info('Champs exclus des paramètres de filtrage et de tri.')->scalarPrototype()->end()->defaultValue([])->end()
			     ->booleanNode('sort_on_to_one_relations')->defaultFalse()->info('Autorise le tri sur les relations ToOne (order[author]=asc).')->end()
			     ->scalarNode('namespace')->defaultValue('Filters')->cannotBeEmpty()->info('Espace de noms des catalogues de filtres générés (<Entité>Filters), relatif à root_namespace.')->end()
			     ->scalarNode('catalogue_interface')->defaultValue('Filters\\CollectionFiltersInterface')->cannotBeEmpty()->info('Contrat implémenté par les catalogues, relatif à root_namespace (à créer dans le projet).')->end()
			     ->scalarNode('status_parameter')->defaultValue('System\\Filter\\StatusParameter')->cannotBeEmpty()->info('Paramètre « status » obligatoire utilisé pour un champ status, relatif à root_namespace (à créer dans le projet).')->end()
			     ->scalarNode('realm_parameter')->defaultValue('System\\Filter\\RealmParameter')->cannotBeEmpty()->info('Paramètre « realm » obligatoire utilisé pour une relation ToOne realm, relatif à root_namespace (à créer dans le projet).')->end()
			     ->end()
			     ->end()
			     ->arrayNode('openapi')
			     ->info('Documentation OpenAPI produite par --with-openapi.')
			     ->addDefaultsIfNotSet()
			     ->children()
			     ->scalarNode('namespace')->defaultValue('OpenApi')->cannotBeEmpty()->info('Espace de noms des classes <Entité>OpenApi et du décorateur OpenApiFactory, relatif à root_namespace (ex. OpenApi → App\OpenApi).')->end()
			     ->scalarNode('shared_class')->defaultValue('System\\ApiDoc')->cannotBeEmpty()->info('Classe des textes partagés (erreurs, phrases communes, champs des traits), relative à root_namespace ou absolue ; créée si elle manque.')->end()
			     ->scalarNode('iri_prefix')->defaultValue('/api')->cannotBeEmpty()->info('Préfixe des IRI d\'exemple, tel que vu par les clients (ex. /profile/api derrière la passerelle).')->end()
			     ->arrayNode('guard_test')
			     ->addDefaultsIfNotSet()
			     ->children()
			     ->scalarNode('namespace')->defaultValue('App\\Tests\\Architecture')->cannotBeEmpty()->info('Espace de noms absolu du test garde-fou OpenApiDocumentationTest.')->end()
			     ->scalarNode('directory')->defaultValue('tests/Architecture')->cannotBeEmpty()->info('Dossier du test garde-fou, relatif au projet.')->end()
			     ->end()
			     ->end()
			     ->arrayNode('roles')
			     ->info('Rôles par opération : security et phrase « Rôle requis » de la description.')
			     ->addDefaultsIfNotSet()
			     ->children()
			     ->booleanNode('enabled')->defaultTrue()->info('false : ni security ni phrase de rôle.')->end()
			     ->scalarNode('admin')->defaultValue('ROLE_SOCIOLINK_ADMIN')->info('Rôle qui ouvre toutes les opérations (null : aucun).')->end()
			     ->scalarNode('read')->defaultValue('ROLE_{ENTITY}_READ')->cannotBeEmpty()->info('Rôle de lecture (Get, GetCollection, Query, QueryCollection) ; {ENTITY} = nom court en MAJUSCULES_SOULIGNÉES.')->end()
			     ->scalarNode('write')->defaultValue('ROLE_{ENTITY}_WRITE')->cannotBeEmpty()->info('Rôle d\'écriture (Post, Patch, toggle, upload).')->end()
			     ->end()
			     ->end()
			     ->end()
			     ->end()
			     ->arrayNode('soft_delete')
			     ->info('Auteur de la corbeille et de l\'effacement (itDeleted, itErased) dans les processeurs de bascule générés.')
			     ->addDefaultsIfNotSet()
			     ->children()
			     ->scalarNode('author_provider')->defaultNull()->info('Service (FQCN) qui donne l\'auteur courant, enregistré dans deletedBy et erasedBy (ex. App\Security\AuthorProvider) ; sans valeur : l\'utilisateur de Security, comparé par getUserIdentifier().')->end()
			     ->scalarNode('author_method')->defaultValue('author')->cannotBeEmpty()->info('Méthode du service author_provider qui renvoie l\'auteur courant.')->end()
			     ->end()
			     ->end()
			     ->arrayNode('write_path')
			     ->info('Chemin d\'écriture commun de l\'application, appelé par les processeurs générés ; sans valeur, les processeurs recopient eux-mêmes le DTO.')
			     ->addDefaultsIfNotSet()
			     ->children()
			     ->scalarNode('hydrator')->defaultNull()->info('Service (FQCN) de recopie DTO → entité : create($dto, $entity, $context) et update($dto, $entity, $context) ; il valide et applique les règles du serveur.')->end()
			     ->scalarNode('file_reader')->defaultNull()->info('Classe (FQCN) qui lit le fichier envoyé : require($context, $champ) statique, UploadedFile ou refus.')->end()
			     ->arrayNode('exclusive_flags')
			     ->info('Indicateur exclusif (un seul élément vrai par périmètre) maintenu après une bascule.')
			     ->addDefaultsIfNotSet()
			     ->children()
			     ->scalarNode('manager')->defaultNull()->info('Service (FQCN) : enforce($entity, <mode>) ; sans manager, rien n\'est appelé.')->end()
			     ->scalarNode('mode')->defaultNull()->info('Second argument d\'enforce(), constante ou cas d\'énumération (ex. App\State\Support\HydrationMode::UPDATE).')->end()
			     ->scalarNode('field')->defaultValue('itDefault')->cannotBeEmpty()->info('Booléen exclusif : seules les entités qui le portent appellent le manager.')->end()
			     ->end()
			     ->end()
			     ->end()
			     ->end()
			     ->arrayNode('copyright')
			     ->info('Bloc Copyright en tête de chaque fichier généré ; sans titulaire, aucun bloc n\'est écrit.')
			     ->addDefaultsIfNotSet()
			     ->children()
			     ->scalarNode('holder')->defaultNull()->info('Titulaire (ex. SocioLINK SAS) ; --copyright-holder le remplace le temps d\'une exécution.')->end()
			     ->scalarNode('author')->defaultNull()->info('Auteur (ex. Prénom NOM <adresse>) ; sans valeur, la ligne Author est omise.')->end()
			     ->end()
			     ->end()
			     ->scalarNode('templates_directory')->defaultNull()->info('Dossier de gabarits Twig prioritaires (surcharge), relatif au projet ou absolu.')->end()
			     ->end();
		}

		/* ── Chargement des services ─── */

		/**
		 * Enregistre GeneratorConfig (valeurs de configuration) puis importe les services du bundle.
		 *
		 * @param array{
		 *     root_namespace: string, source_dir: string, entity_namespace: string, dto_namespace: string,
		 *     state_namespace: string, tests: array{namespace: string, directory: string}, admin_role: string,
		 *     system_fields: list<string>, update_system_fields: list<string>, boolean_special_fields: list<string>,
		 *     custom_types: array<string, string>,
		 *     filters: array{
		 *         excluded_fields: list<string>, sort_on_to_one_relations: bool, namespace: string,
		 *         catalogue_interface: string, status_parameter: string, realm_parameter: string
		 *     },
		 *     openapi: array{
		 *         namespace: string, shared_class: string, iri_prefix: string,
		 *         guard_test: array{namespace: string, directory: string},
		 *         roles: array{enabled: bool, admin: string|null, read: string, write: string}
		 *     },
		 *     soft_delete: array{author_provider: string|null, author_method: string},
		 *     write_path: array{hydrator: string|null, file_reader: string|null, exclusive_flags: array{manager: string|null, mode: string|null, field: string}},
		 *     copyright: array{holder: string|null, author: string|null},
		 *     templates_directory: string|null
		 * } $config
		 */
		public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void {
			$container->services()
			          ->set(GeneratorConfig::class)
			          ->args([
				                 '$projectDir'           => '%kernel.project_dir%',
				                 '$rootNamespace'        => $config['root_namespace'],
				                 '$sourceDir'            => $config['source_dir'],
				                 '$entityNamespace'      => $config['entity_namespace'],
				                 '$dtoNamespace'         => $config['dto_namespace'],
				                 '$stateNamespace'       => $config['state_namespace'],
				                 '$testNamespace'        => $config['tests']['namespace'],
				                 '$testDirectory'        => $config['tests']['directory'],
				                 '$adminRole'            => $config['admin_role'],
				                 '$systemFields'         => $config['system_fields'],
				                 '$updateSystemFields'   => $config['update_system_fields'],
				                 '$booleanSpecialFields' => $config['boolean_special_fields'],
				                 '$templatesDirectory'   => $config['templates_directory'],
				                 '$filterExcludedFields' => $config['filters']['excluded_fields'],
				                 '$sortOnToOneRelations' => $config['filters']['sort_on_to_one_relations'],
				                 '$customTypes'          => $config['custom_types'],
				                 '$filterNamespace'      => $config['filters']['namespace'],
				                 '$filterInterface'      => $config['filters']['catalogue_interface'],
				                 '$statusParameter'      => $config['filters']['status_parameter'],
				                 '$realmParameter'       => $config['filters']['realm_parameter'],
				                 '$openapiNamespace'     => $config['openapi']['namespace'],
				                 '$openapiSharedClass'   => $config['openapi']['shared_class'],
				                 '$openapiIriPrefix'     => $config['openapi']['iri_prefix'],
				                 '$guardTestNamespace'   => $config['openapi']['guard_test']['namespace'],
				                 '$guardTestDirectory'   => $config['openapi']['guard_test']['directory'],
				                 '$rolesEnabled'         => $config['openapi']['roles']['enabled'],
				                 '$rolesAdmin'           => $config['openapi']['roles']['admin'],
				                 '$rolesRead'            => $config['openapi']['roles']['read'],
				                 '$rolesWrite'           => $config['openapi']['roles']['write'],
				                 '$copyrightHolder'      => $config['copyright']['holder'],
				                 '$copyrightAuthor'      => $config['copyright']['author'],
				                 '$authorProvider'       => $config['soft_delete']['author_provider'],
				                 '$authorMethod'         => $config['soft_delete']['author_method'],
				                 '$hydrator'             => $config['write_path']['hydrator'],
				                 '$fileReader'           => $config['write_path']['file_reader'],
				                 '$exclusiveFlagManager' => $config['write_path']['exclusive_flags']['manager'],
				                 '$exclusiveFlagMode'    => $config['write_path']['exclusive_flags']['mode'],
				                 '$exclusiveFlagField'   => $config['write_path']['exclusive_flags']['field'],
			                 ]);

			$container->import('../config/services.php');
		}
	}
