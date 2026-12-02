# Changelog

Toutes les modifications notables de ce bundle sont consignées dans ce fichier.

Le format suit [Keep a Changelog 1.1.0](https://keepachangelog.com/fr/1.1.0/) et le projet respecte le
[versionnage sémantique 2.0.0](https://semver.org/lang/fr/) (voir [Versions](README.md#versions)).
Les ruptures de compatibilité sont signalées par **⚠ Rupture**.

## [Non publié]

## [2.5.0] — 2026-12-02
 mineure : tout est sur configuration (`write_path`) ; sans elle, la génération est celle de la 2.4.0.

### Ajouté

- Section `write_path` : chemin d'écriture commun de l'application, appelé par les processeurs générés.
  - `hydrator` : les processeurs de création et de modification délèguent la recopie, les règles du serveur et la validation
    (`create()` / `update()`) ; ni réflexion ni `ValidatorInterface` dans le processeur.
  - `file_reader` : les processeurs d'envoi de fichier lisent le fichier par `Classe::require($context, 'champ')`.
  - `exclusive_flags` (`manager`, `mode`, `field`) : après une bascule, `enforce($entité, mode)` pour une entité qui porte
    le booléen exclusif (`itDefault` par défaut).

## [2.4.0] — 2026-12-02
 mineure : la nouvelle option est facultative ; sans elle, l'auteur reste l'utilisateur de Security.

### Ajouté

- Option `soft_delete.author_provider` (et `soft_delete.author_method`, `author` par défaut) : service qui donne l'auteur
  courant de la corbeille et de l'écrasement. Il est injecté dans les processeurs de bascule générés, fournit `deletedBy` et
  `erasedBy`, et reconnaît l'auteur de la suppression par la forme texte de l'identifiant (UUID de profil). Sans lui, les
  processeurs passaient l'utilisateur de Security à `setDeletedBy()` et appelaient `getUserIdentifier()` sur `deletedBy` :
  erreur 500 dès que `deletedBy` est un identifiant et non une entité utilisateur.

### Modifié

- Restauration (`itDeleted: false`) et écrasement (`itErased: true`) : permis à l'**auteur de la suppression ou au rôle
  `admin_role`** (auparavant à l'auteur seul). Le contrôle est une méthode privée `isDeleterOrAdmin()` du processeur généré.
- Messages d'erreur ajustés : « Seul l'auteur de la suppression ou un administrateur peut restaurer / écraser cette ressource. »

## [2.3.0] — 2026-12-01

Version mineure : tout ce qui suit est sur option (`--with-openapi`) ou sur configuration (`copyright.*`) ; sans elles, la
génération est celle de la 2.2.0.

### Ajouté

- Option `--with-openapi` : squelettes de la documentation OpenAPI, posés sur le code tel qu'il est (une ressource déjà
  générée est complétée **sans** `--force`) ; rien de rédigé n'est jamais écrasé, une seconde exécution ne change aucun fichier.
  - `#[ApiResource]` : `description: <Entité>OpenApi::RESOURCE_DESC`, et sur chaque opération qui n'en a pas
    `openapi: new OpenApiOperation(summary: …, description: …)` (description = texte rédigé + erreurs communes d'`ApiDoc` +
    phrase du rôle requis) et `security:` (opérations GraphQL comprises). Une opération complétée s'écrit un argument par ligne.
  - `#[ApiProperty(description, example)]` sur chaque champ exposé de l'entité, et sur la propriété d'un trait ou d'une classe
    parente du projet (textes dans `ApiDoc`, une seule fois) ; pas d'exemple pour une liste ou une `Collection`.
  - DTO : `#[ApiProperty(description: '')]` devient l'attribut documenté, avec la même constante que le champ de l'entité
    (rédaction unique), et `required: true` sur `NotNull` / `NotBlank` sans `allowNull: true`.
  - Listes fermées : `openapiContext: ['x-enumDescriptions' => …_CHOICES]`, clés tirées des constantes de l'`Assert\Choice`.
  - Classes de textes `<Entité>OpenApi` (`RESOURCE_DESC`, `<OP>_SUMMARY` / `<OP>_DESC`, `FIELD_*`, `FIELD_*_EXAMPLE`,
    `FIELD_*_CHOICES`) et `ApiDoc` (exemples, erreurs 400 / 401 / 403 / 404 / 422 / 429 de la passerelle Developer et de l'API,
    phrases communes, rôle requis), créées ou complétées des seules constantes manquantes. Exemples déduits du mapping
    (UUID, dates, booléens, IRI d'une relation), les autres à rédiger.
  - Rôles par opération : `ROLE_<ENTITÉ>_READ` (Get, GetCollection, Query, QueryCollection) et `ROLE_<ENTITÉ>_WRITE` (Post,
    Patch), ouverts au rôle administrateur ; un `security` écrit à la main est gardé et cité dans la description.
  - Décorateur `OpenApiFactory` (`x-tagGroups` par module) et test garde-fou `OpenApiDocumentationTest` (rapport
    `var/openapi-documentation-report.txt`, `DOC_BLOCKING = false`), créés s'ils manquent, jamais réécrits.
- Configuration `openapi.*` : `namespace`, `shared_class` (défaut `System\ApiDoc`), `iri_prefix`, `guard_test.*`,
  `roles.*` (`enabled`, `admin`, `read`, `write`).
- Bloc Copyright en tête de **chaque** fichier généré (gabarits existants compris), dans la forme des fichiers des projets, avec
  la date de génération et une description propre au fichier. Titulaire et auteur configurables (`copyright.holder`,
  `copyright.author`), titulaire remplaçable par `--copyright-holder` ; sans titulaire, aucun bloc et un avis dans la console.
- Dépendance de développement `api-platform/openapi`.

### Corrigé

- La découverte des entités n'avale plus les erreurs de Doctrine : un EntityManager qui ne démarre pas (par exemple une
  `DATABASE_URL` mal formée hors du conteneur) ou un mapping illisible arrête la commande avec la cause, au lieu d'un faux
  « Aucune entité Doctrine trouvée ». Seules les classes sans mapping sont écartées sans message.
- `DtoBuilder` : la constante `API_PROPERTY_LINE` s'était intercalée entre le docblock de `buildUsesBlock()` et sa méthode, ce
  qui faisait échouer PHPStan (`composer check`).
- Le remplacement d'une sous-ressource par `--force` retire les imports générés que l'ancienne était seule à référencer ; les
  imports avec alias (`use … as …`) sont reconnus.

## [2.2.0] — 2026-10-20

### Ajouté

- Chaque paramètre de filtrage généré dans un catalogue `<Entité>Filters` reçoit l'argument `description: ''` sur son
  `QueryParameter`, la description (en français) étant laissée **vide**, à compléter d'après la feuille de route front
  (une fiche par collection). Les paramètres système `status` et `realm` (classes de l'application) en sont dispensés.
  Un test d'architecture côté application (qui refuse une description vide) garantit ainsi que tout nouveau filtre est
  documenté avant d'être exposé. Prolonge à la couche filtres le scaffold `#[ApiProperty(description: '')]` des DTO
  introduit en [2.1.0].

## [2.1.0] — 2026-10-20

### Ajouté

- Chaque propriété des DTO générés (création, mise à jour, bascule de booléens, DTO individuel par booléen) reçoit
  l'attribut `#[ApiProperty(description: '')]`, avec l'import `ApiPlatform\Metadata\ApiProperty`. La description, en
  français, est laissée **vide**, à compléter d'après la feuille de route front (référence API, une fiche par ressource).
  Un test d'architecture côté application (qui refuse une description vide) garantit ainsi que tout nouveau DTO est
  documenté avant d'être exposé. L'attribut est préfixé aux éventuelles contraintes `#[Assert\*]` déjà recopiées, sans
  les modifier.

## [2.0.0] — 2026-10-04

Version majeure : la forme du code généré change (voir « Migrer depuis 1.x » dans le [README](README.md#migrer-depuis-1x)).

### Modifié

- **⚠ Rupture** — Les filtres ne sont plus déclarés en `parameters: [...]` sur `#[ApiResource]` : chaque entité reçoit un
  **catalogue de filtres** `<Entité>Filters` (classe de l'application, `Filters/<Sous-espace>/`) que `GetCollection` et
  `QueryCollection` désignent par `extraProperties: ['collection_filters' => <Entité>Filters::class]`. C'est la façon de
  déclarer les filtres des API EasyTax. Le code généré change de forme (nouveau fichier, entité allégée) ; une régénération
  (`--force`) migre les entités existantes, écrase les catalogues existants et retire les imports devenus inutiles.
- Un champ `status` produit `new StatusParameter(required: true)` et un champ `realm` (relation ToOne ou colonne `uuid`)
  `new RealmParameter(required: true)`, au lieu d'un `QueryParameter` générique. Les tests générés (`--with-tests`) ajoutent
  ces paramètres obligatoires à chaque requête de collection.
- Une sous-ressource (`--sub-resources`) désigne le catalogue de l'entité enfant, généré au besoin.
- `--only-resource` et `--all` génèrent aussi le catalogue (l'entité y renvoie).
- Le catalogue n'est écrit que si l'injection dans l'entité a lieu : plus de fichier orphelin quand la ressource existe déjà.

### Ajouté

- Générateur de catalogue (`FilterCatalogueBuilder`, gabarit `filters.php.twig`, surchargeable comme les autres) ; un contrat
  du même espace de noms que le catalogue n'est pas importé.
- Configuration `filters.namespace`, `filters.catalogue_interface`, `filters.status_parameter` et `filters.realm_parameter` :
  les classes du contrat, de `StatusParameter` et de `RealmParameter` appartiennent à l'application et se règlent
  (défauts : `Filters`, `Filters\CollectionFiltersInterface`, `System\Filter\StatusParameter`, `System\Filter\RealmParameter`,
  relatifs à `root_namespace`). Le bundle ne les génère pas : voir « Ce que l'application doit fournir » dans le README.

## [1.0.1] — 2026-10-01

### Modifié

- Déplacement de la déclaration des paramètres de filtrage `#[QueryParameter]` (`parameters: [...]`)
  directement sur l'attribut `#[ApiResource]` (ressource principale et sous-ressources) plutôt que sur
  l'opération `GetCollection`. Cela permet à API Platform de cascader automatiquement et sans duplication
  les paramètres à la fois sur les collections REST et GraphQL.
- Simplification de la déclaration des opérations : `new GetCollection()` devient compact, et
  `graphQlOperations` ne duplique plus la liste des filtres.
- L'option `--graphql-filters` est conservée pour compatibilité ascendante (devenue implicite / no-op).

## [1.0.0] — 2026-09-30

Première version publiée. Les projets qui suivaient `dev-main` peuvent passer à la contrainte `^1.0`.

### Ajouté

- Commande `generate:resource` (alias `sociolink:api-resource:generate`) : génère depuis les entités
  Doctrine les DTOs (création, modification, toggle, booléens détachés, upload VichUploader), les State
  Processors et Providers, les tests fonctionnels (`--with-tests`) et injecte `#[ApiResource]` dans l'entité.
- Filtres générés en paramètres `#[QueryParameter]` sur `GetCollection` (et `QueryCollection` avec
  `--graphql-filters`) ; migration des anciens `#[ApiFilter]` de classe avec `--force`.
- Sous-ressources pour les relations `OneToMany` (`--sub-resources`).
- Options de génération : `--force`, `--reinit`, `--dry-run`, `--preview`, `--only-resource`, `--all`,
  `--with-provider`, `--toggle-boolean`, `--detach-boolean`, `--with-mercure`, `--public`.
- Configuration `sociolink_api_resource.*` (espaces de noms, dossiers, rôles, champs système), dont
  `custom_types` pour mapper des types Doctrine personnalisés ; `phone_number`
  (odolbeau/phone-number-bundle) reconnu sans configuration.
- Détection dynamique du champ identifiant des entités (plus de `id` codé en dur).
- Recette Symfony Flex (`recipe/`, compilée dans `flex/` par `recipe/build.php`).
- CI GitHub Actions : PHP 8.5 × Symfony 7.4 / 8.0 / 8.1, et dépendances minimales (`--prefer-lowest`).

### Corrigé

- La ressource principale est toujours le premier `#[ApiResource]` de la classe, et chaque sous-ressource
  porte un `shortName` propre (`{Parent}{Enfant}`) : API Platform ne renomme plus la ressource principale
  (`Place2`, URI `/activity/place2s`).
- Une sous-ressource existante est reconnue même dans un fichier réaligné par l'IDE
  (`uriTemplate : '…'`) : `--force` la remplace au lieu de la dupliquer.
- `--force --reinit` retire les sous-ressources dont la relation n'existe plus sur l'entité.

[Non publié]: https://github.com/SocioLink/ApiResourceBundle/compare/v2.3.0...HEAD
[2.3.0]: https://github.com/SocioLink/ApiResourceBundle/compare/v2.2.0...v2.3.0
[2.2.0]: https://github.com/SocioLink/ApiResourceBundle/compare/v2.1.0...v2.2.0
[2.1.0]: https://github.com/SocioLink/ApiResourceBundle/compare/v2.0.0...v2.1.0
[2.0.0]: https://github.com/SocioLink/ApiResourceBundle/compare/v1.0.1...v2.0.0
[1.0.1]: https://github.com/SocioLink/ApiResourceBundle/compare/v1.0.0...v1.0.1
[1.0.0]: https://github.com/SocioLink/ApiResourceBundle/releases/tag/v1.0.0
