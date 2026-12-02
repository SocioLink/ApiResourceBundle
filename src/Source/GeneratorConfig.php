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
	 * Description: Configuration résolue du générateur, construite par ApiResourceBundle à partir de la clé
	 *              sociolink_api_resource.
	 *              Regroupe tout ce qui était auparavant codé en dur : racine PSR-4 et dossier des sources, espaces de noms
	 *              des entités, DTOs et State (stockés en absolu), espace de noms et dossier des tests générés, rôle
	 *              d'administration, champs système exclus des CreateDto et UpdateDto, booléens soft-delete/soft-erase,
	 *              champs exclus des filtres, tri sur les relations ToOne, catalogues de filtres (espace de noms, contrat
	 *              et paramètres status/realm de l'application), documentation OpenApi de --with-openapi (espace de noms des
	 *              classes de textes, classe partagée ApiDoc, préfixe des IRI d'exemple, test garde-fou, rôles par
	 *              opération), bloc Copyright des fichiers générés (titulaire, auteur) et dossier de surcharge des gabarits.
	 *              Les valeurs par défaut reproduisent les conventions historiques : un projet standard n'a aucune
	 *              configuration à écrire. Le chemin du projet est normalisé en séparateurs « / » (Windows compris).
	 */

	declare(strict_types=1);

	namespace SocioLink\ApiResourceBundle\Source;

	/**
	 * Configuration résolue du bundle : tout ce qui, dans la version « commande de projet », était
	 * codé en dur (espace de noms `App\`, dossier `src/`, rôle `ROLE_ADMIN`, champs système).
	 *
	 * Les valeurs par défaut reproduisent exactement le comportement historique : un projet qui
	 * suit les conventions actuelles n'a AUCUNE configuration à écrire.
	 *
	 * Les espaces de noms `entity`, `dto`, `state` et `filters`, ainsi que les classes du contrat des catalogues
	 * (`filterInterface`, `statusParameter`, `realmParameter`), sont exprimés RELATIVEMENT à `rootNamespace`
	 * en entrée (ex. 'Entity'), et stockés en absolu (ex. 'App\Entity').
	 *
	 * @internal Construit par ApiResourceBundle à partir de la configuration `sociolink_api_resource`.
	 */
	final readonly class GeneratorConfig {
		/**
		 * Champs exclus du DTO de CRÉATION (CreateDto).
		 *
		 * Auto-gérés par Doctrine/listeners, ou exposés via des endpoints dédiés (status, toggle, soft-delete).
		 *
		 * @var list<string>
		 */
		public const array DEFAULT_SYSTEM_FIELDS = [
			'details', 'status', 'createdAt', 'updatedAt', 'deletedAt', 'erasedAt',
			'createdBy', 'updatedBy', 'deletedBy', 'erasedBy', 'itDeleted', 'itErased',
		];

		/**
		 * Champs exclus du DTO de MISE À JOUR (UpdateDto).
		 *
		 * Contrairement à DEFAULT_SYSTEM_FIELDS, status/itDeleted/itErased n'y figurent PAS : ils sont
		 * inclus dans UpdateDto/UpdateProcessor avec une logique dédiée.
		 *
		 * @var list<string>
		 */
		public const array DEFAULT_UPDATE_SYSTEM_FIELDS = [
			'details', 'createdAt', 'updatedAt', 'deletedAt', 'erasedAt', 'createdBy', 'updatedBy', 'deletedBy', 'erasedBy',
		];

		/**
		 * Champs booléens à logique métier spéciale (soft-delete / soft-erase).
		 *
		 * @var list<string>
		 */
		public const array DEFAULT_BOOLEAN_SPECIAL_FIELDS = ['itDeleted', 'itErased'];

		/**
		 * Types Doctrine personnalisés reconnus sans configuration : nom du type → classe PHP hydratée.
		 * `phone_number` : odolbeau/phone-number-bundle (Misd\PhoneNumberBundle\Doctrine\DBAL\Types\PhoneNumberType).
		 *
		 * @var array<string, string>
		 */
		public const array DEFAULT_CUSTOM_TYPES = ['phone_number' => 'libphonenumber\\PhoneNumber'];

		/**
		 * Types Doctrine personnalisés : nom du type → FQCN de la classe hydratée (DEFAULT_CUSTOM_TYPES complétés
		 * ou redéfinis par la configuration `custom_types`).
		 *
		 * @var array<string, string>
		 */
		public array $customTypes;

		/** Racine PSR-4 du projet (ex. 'App'), sans antislash final. */
		public string $rootNamespace;

		/** Espace de noms absolu des entités (ex. 'App\Entity'). */
		public string $entityNamespace;

		/** Espace de noms absolu des DTOs générés (ex. 'App\DTO'). */
		public string $dtoNamespace;

		/** Espace de noms absolu des Processors/Providers générés (ex. 'App\State'). */
		public string $stateNamespace;

		/** Espace de noms absolu des tests fonctionnels générés (ex. 'App\Tests\Functional'). */
		public string $testNamespace;

		/** Espace de noms absolu des catalogues de filtres générés (ex. 'App\Filters'). */
		public string $filterNamespace;

		/** FQCN du contrat des catalogues, propre à l'application (ex. 'App\Filters\CollectionFiltersInterface'). */
		public string $filterInterface;

		/** FQCN du paramètre de filtre « status » obligatoire, propre à l'application (ex. 'App\System\Filter\StatusParameter'). */
		public string $statusParameterClass;

		/** FQCN du paramètre de filtre « realm » obligatoire, propre à l'application (ex. 'App\System\Filter\RealmParameter'). */
		public string $realmParameterClass;

		/** Espace de noms absolu des classes de constantes OpenApi générées (ex. 'App\OpenApi'). */
		public string $openapiNamespace;

		/** FQCN de la classe de textes partagés (ex. 'App\System\ApiDoc'), créée par --with-openapi si elle manque. */
		public string $openapiSharedClass;

		/** Préfixe des IRI d'exemple de la documentation (ex. '/profile/api'), sans « / » final. */
		public string $openapiIriPrefix;

		/** Espace de noms absolu du test garde-fou de la documentation (ex. 'App\Tests\Architecture'). */
		public string $guardTestNamespace;

		/** Dossier du test garde-fou, relatif au projet (ex. 'tests/Architecture'). */
		public string $guardTestDirectory;

		/** Vrai si --with-openapi pose `security:` sur les opérations et cite le rôle requis dans leur description. */
		public bool $rolesEnabled;

		/** Rôle qui ouvre toutes les opérations (ex. 'ROLE_SOCIOLINK_ADMIN'), ou null pour n'en citer aucun. */
		public string|null $rolesAdmin;

		/** Modèle du rôle de lecture ; {ENTITY} devient le nom court de l'entité en MAJUSCULES_SOULIGNÉES. */
		public string $rolesRead;

		/** Modèle du rôle d'écriture ; {ENTITY} comme pour $rolesRead. */
		public string $rolesWrite;

		/** Titulaire du bloc Copyright des fichiers générés (ex. 'SocioLINK SAS'), ou null : aucun bloc écrit. */
		public string|null $copyrightHolder;

		/** Auteur cité dans le bloc Copyright (ex. 'Xavier KONGOLO <xsompwe@gmail.com>'), ou null : ligne omise. */
		public string|null $copyrightAuthor;

		/** Service (FQCN) qui donne l'auteur de la corbeille et de l'effacement, ou null : l'utilisateur de Security. */
		public string|null $authorProvider;

		/** Méthode du service $authorProvider qui renvoie l'auteur courant. */
		public string $authorMethod;

		/** Service de recopie DTO → entité appelé par les processeurs de création et de modification, ou null : recopie générée. */
		public string|null $hydrator;

		/** Classe qui lit le fichier envoyé (require($context, $champ) statique), ou null : lecture générée. */
		public string|null $fileReader;

		/** Service qui maintient l'indicateur exclusif après une bascule (enforce($entity, $mode)), ou null. */
		public string|null $exclusiveFlagManager;

		/** Second argument d'enforce() (« Classe::CAS »), ou null. */
		public string|null $exclusiveFlagMode;

		/** Booléen exclusif qui déclenche l'appel du manager. */
		public string $exclusiveFlagField;

		/** Dossier absolu du projet, séparateurs normalisés en « / », sans « / » final. */
		public string $projectDir;

		/*
		 * Paramètre $projectDir           : chemin absolu du projet (kernel.project_dir).
		 * Paramètre $rootNamespace        : racine PSR-4 correspondant à $sourceDir.
		 * Paramètre $sourceDir            : dossier des sources, relatif au projet.
		 * Paramètres $entity/$dto/$state  : espaces de noms relatifs à $rootNamespace.
		 * Paramètre $testNamespace        : espace de noms absolu des tests générés.
		 * Paramètre $testDirectory        : dossier des tests générés, relatif au projet.
		 * Paramètre $adminRole            : rôle requis pour lever un soft-erase (itErased).
		 * Paramètre $templatesDirectory   : dossier de gabarits Twig prioritaires (surcharge), ou null.
		 * Paramètre $filterExcludedFields : champs exclus des paramètres de filtrage et de tri.
		 * Paramètre $sortOnToOneRelations : autorise le tri sur les relations ToOne (order[author]=asc).
		 * Paramètre $customTypes          : types Doctrine personnalisés ajoutés ou redéfinis (nom → FQCN).
		 * Paramètre $filterNamespace      : espace de noms des catalogues de filtres, relatif à $rootNamespace.
		 * Paramètre $filterInterface      : contrat des catalogues, relatif à $rootNamespace.
		 * Paramètres $status/$realm       : paramètres « status » et « realm » obligatoires, relatifs à $rootNamespace.
		 * Paramètre $openapiNamespace     : espace de noms des classes OpenApi, relatif à $rootNamespace (un espace de noms déjà
		 *                                   préfixé par la racine, ex. 'App\OpenApi', est accepté tel quel).
		 * Paramètre $openapiSharedClass   : classe de textes partagés, relative à $rootNamespace ou absolue.
		 * Paramètre $openapiIriPrefix     : préfixe des IRI d'exemple (ex. '/profile/api').
		 * Paramètres $guardTest*          : espace de noms absolu et dossier (relatif au projet) du test garde-fou.
		 * Paramètres $roles*              : rôles par opération (activation, rôle administrateur, modèles lecture/écriture).
		 * Paramètres $copyright*          : titulaire et auteur du bloc Copyright des fichiers générés.
		 * Paramètres $author*             : service et méthode qui donnent l'auteur de la corbeille et de l'effacement.
		 * Paramètres $hydrator, $fileReader, $exclusiveFlag* : chemin d'écriture commun de l'application (write_path).
		 */
		/**
		 * @param list<string>          $systemFields
		 * @param list<string>          $updateSystemFields
		 * @param list<string>          $booleanSpecialFields
		 * @param list<string>          $filterExcludedFields
		 * @param array<string, string> $customTypes Types Doctrine personnalisés ajoutés ou redéfinis (nom → FQCN)
		 */
		public function __construct(
			string             $projectDir,
			string             $rootNamespace = 'App',
			public string      $sourceDir = 'src',
			string             $entityNamespace = 'Entity',
			string             $dtoNamespace = 'DTO',
			string             $stateNamespace = 'State',
			string             $testNamespace = 'App\\Tests\\Functional',
			public string      $testDirectory = 'tests/Functional',
			public string      $adminRole = 'ROLE_ADMIN',
			public array       $systemFields = self::DEFAULT_SYSTEM_FIELDS,
			public array       $updateSystemFields = self::DEFAULT_UPDATE_SYSTEM_FIELDS,
			public array       $booleanSpecialFields = self::DEFAULT_BOOLEAN_SPECIAL_FIELDS,
			public string|null $templatesDirectory = null,
			public array       $filterExcludedFields = [],
			public bool        $sortOnToOneRelations = false,
			array              $customTypes = [],
			string             $filterNamespace = 'Filters',
			string             $filterInterface = 'Filters\\CollectionFiltersInterface',
			string             $statusParameter = 'System\\Filter\\StatusParameter',
			string             $realmParameter = 'System\\Filter\\RealmParameter',
			string             $openapiNamespace = 'OpenApi',
			string             $openapiSharedClass = 'System\\ApiDoc',
			string             $openapiIriPrefix = '/api',
			string             $guardTestNamespace = 'App\\Tests\\Architecture',
			string             $guardTestDirectory = 'tests/Architecture',
			bool               $rolesEnabled = true,
			string|null        $rolesAdmin = 'ROLE_SOCIOLINK_ADMIN',
			string             $rolesRead = 'ROLE_{ENTITY}_READ',
			string             $rolesWrite = 'ROLE_{ENTITY}_WRITE',
			string|null        $copyrightHolder = null,
			string|null        $copyrightAuthor = null,
			string|null        $authorProvider = null,
			string             $authorMethod = 'author',
			string|null        $hydrator = null,
			string|null        $fileReader = null,
			string|null        $exclusiveFlagManager = null,
			string|null        $exclusiveFlagMode = null,
			string             $exclusiveFlagField = 'itDefault',
		) {
			$this->projectDir      = rtrim(str_replace('\\', '/', $projectDir), '/');
			$this->rootNamespace   = trim($rootNamespace, '\\');
			$this->entityNamespace = $this->rootNamespace . '\\' . trim($entityNamespace, '\\');
			$this->dtoNamespace    = $this->rootNamespace . '\\' . trim($dtoNamespace, '\\');
			$this->stateNamespace  = $this->rootNamespace . '\\' . trim($stateNamespace, '\\');
			$this->testNamespace   = trim($testNamespace, '\\');

			$this->filterNamespace      = $this->rootNamespace . '\\' . trim($filterNamespace, '\\');
			$this->filterInterface      = $this->rootNamespace . '\\' . trim($filterInterface, '\\');
			$this->statusParameterClass = $this->rootNamespace . '\\' . trim($statusParameter, '\\');
			$this->realmParameterClass  = $this->rootNamespace . '\\' . trim($realmParameter, '\\');

			$openapiNamespace         = trim($openapiNamespace, '\\');
			$this->openapiNamespace   = str_starts_with($openapiNamespace, $this->rootNamespace . '\\') ? $openapiNamespace : $this->rootNamespace . '\\' . $openapiNamespace;
			$openapiSharedClass       = trim($openapiSharedClass, '\\');
			$this->openapiSharedClass = str_starts_with($openapiSharedClass, $this->rootNamespace . '\\') ? $openapiSharedClass : $this->rootNamespace . '\\' . $openapiSharedClass;
			$this->openapiIriPrefix   = rtrim($openapiIriPrefix, '/');
			$this->guardTestNamespace = trim($guardTestNamespace, '\\');
			$this->guardTestDirectory = trim(str_replace('\\', '/', $guardTestDirectory), '/');
			$this->rolesEnabled       = $rolesEnabled;
			$this->rolesAdmin         = $rolesAdmin !== null && trim($rolesAdmin) !== '' ? trim($rolesAdmin) : null;
			$this->rolesRead          = $rolesRead;
			$this->rolesWrite         = $rolesWrite;
			$this->copyrightHolder    = $copyrightHolder !== null && trim($copyrightHolder) !== '' ? trim($copyrightHolder) : null;
			$this->copyrightAuthor    = $copyrightAuthor !== null && trim($copyrightAuthor) !== '' ? trim($copyrightAuthor) : null;
			$this->authorProvider     = $authorProvider !== null && trim($authorProvider, ' \\') !== '' ? trim($authorProvider, ' \\') : null;
			$this->authorMethod       = $authorMethod;
			$this->hydrator             = self::fqcnOrNull($hydrator);
			$this->fileReader           = self::fqcnOrNull($fileReader);
			$this->exclusiveFlagManager = self::fqcnOrNull($exclusiveFlagManager);
			$this->exclusiveFlagMode    = self::fqcnOrNull($exclusiveFlagMode);
			$this->exclusiveFlagField   = $exclusiveFlagField;
			$this->customTypes     = array_map(static fn(string $class): string => ltrim($class, '\\'), $customTypes + self::DEFAULT_CUSTOM_TYPES);
		}

		/**
		 * Normalise un nom de classe facultatif : sans espaces ni « \ » de tête ; chaîne vide → null.
		 *
		 * @param string|null $value Valeur de configuration
		 *
		 * @return string|null Nom de classe, ou null
		 */
		private static function fqcnOrNull(string|null $value): string|null {
			$value = $value === null ? '' : trim($value, " \\");

			return $value === '' ? null : $value;
		}
	}
