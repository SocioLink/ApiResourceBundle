# SocioLink\ApiResourceBundle

[![Packagist](https://img.shields.io/packagist/v/sociolink/api-resource-bundle.svg)](https://packagist.org/packages/sociolink/api-resource-bundle)
[![License](https://img.shields.io/badge/license-proprietary-red.svg)](LICENSE)
[![PHP](https://img.shields.io/badge/php-%3E%3D8.5-777bb4.svg)](composer.json)

Génère les ressources API Platform (DTOs, State Processors/Providers, paramètres de filtrage
`#[QueryParameter]`) à partir des entités Doctrine, via une commande CLI interactive.

**Outil de développement.** Le code qu'il génère ne référence jamais le bundle — il ne dépend que
d'API Platform, de Symfony et de Doctrine — et fonctionne donc en production sans lui.

> **Licence.** Ce dépôt est public afin d'être distribué via Packagist, mais il n'est **pas**
> open source : aucun droit d'utilisation, de modification ou de redistribution n'est accordé en
> dehors des projets explicitement autorisés par l'auteur. Voir [LICENSE](LICENSE).

## Prérequis

|              | Minimum                                                                         |
|--------------|---------------------------------------------------------------------------------|
| PHP          | 8.5                                                                             |
| Symfony      | 7.4 (compatible 7.4, 8.0, 8.1 et suivants)                                      |
| API Platform | 5.0, composants `metadata`, `state`, `doctrine-orm` et `validator`              |
| Doctrine     | ORM 3.5, DBAL 4.0                                                               |

Le bundle dépend des **composants** d'API Platform, jamais du paquet monolithique `api-platform/core`.
Il s'installe donc sans rien retirer, que le projet utilise les composants (`api-platform/symfony`,
installation actuelle) ou `api-platform/core` (qui remplace ces composants). Les tests générés par
`--with-tests` utilisent en plus `api-platform/test` (`ApiPlatform\Test\ApiTestCase`) :

```bash
composer require --dev api-platform/test
```

Le code généré référence `ApiPlatform\OpenApi\Model\Operation` (paquet `api-platform/openapi`, présent dans tout
projet `api-platform/symfony`) dès que la documentation OpenAPI est générée (voir [Documentation OpenAPI](#documentation-openapi)).

Le bundle reconnaît sans configuration le type Doctrine `phone_number`
d'[odolbeau/phone-number-bundle](https://github.com/odolbeau/phone-number-bundle) (`^4.2`, voir
[Types Doctrine personnalisés](#types-doctrine-personnalisés)). Ce bundle n'est **pas** une dépendance
obligatoire : seuls les projets qui stockent des numéros de téléphone l'installent, en `require`, car
leurs entités en dépendent aussi en production.

## Installation

```bash
composer require --dev sociolink/api-resource-bundle:^2.0
```

### Versions

Le bundle suit le [versionnage sémantique](https://semver.org/lang/fr/) ; chaque version est un tag
Git `vX.Y.Z`, publié sur Packagist, et décrite dans le [CHANGELOG](CHANGELOG.md). Préférez la contrainte
`^2.0` à `dev-main` : `composer update` n'apporte alors que des versions publiées et compatibles.

Le **contrat public**, dont toute rupture impose une version majeure, comprend : le nom et les options de
la commande, les clés de configuration `sociolink_api_resource.*`, et la forme du code généré (noms et
emplacements des fichiers, `shortName` et URIs des ressources). Les classes internes (`@internal`) n'en
font pas partie.

### Avec Symfony Flex

Dans un projet utilisant **Symfony Flex** (tout projet créé avec `symfony new` ou `symfony/skeleton`),
le bundle est enregistré automatiquement. Le paquet étant installé avec `--dev`, Flex le réserve aux
environnements `dev` et `test`.

Par défaut, Flex applique une recette **auto-générée**, qui enregistre le bundle sans créer de fichier
de configuration (toutes les clés sont optionnelles, voir [Configuration](#configuration)) :

```
Configuring sociolink/api-resource-bundle (>=1.0): From auto-generated recipe
```

Le dépôt publie aussi sa **propre recette** (dossier `flex/`, compilé depuis `recipe/`), qui crée en
plus `config/packages/sociolink_api_resource.yaml`, toutes les clés en commentaire avec leur valeur par
défaut. Pour l'utiliser, déclarez ce dépôt de recettes dans le `composer.json` **du projet**, avant
d'installer le bundle :

```json
"extra": {
    "symfony": {
        "endpoint": [
            "https://api.github.com/repos/SocioLink/ApiResourceBundle/contents/flex/index.json",
            "flex://defaults"
        ]
    }
}
```

`flex://defaults` conserve les recettes officielles de Symfony pour les autres paquets. Composer
affiche alors `From github.com/SocioLink/ApiResourceBundle:main`.

### Sans Flex

Ajoutez le bundle à la main dans `config/bundles.php` :

```php
return [
    // ...
    SocioLink\ApiResourceBundle\ApiResourceBundle::class => ['dev' => true, 'test' => true],
];
```

## Utilisation

```bash
# Menu interactif (terminal requis) : entités regroupées par namespace, « All » en dernier
php bin/console generate:resource

# Une entité précise — nom court ou FQCN
php bin/console generate:resource Article
php bin/console generate:resource 'App\Entity\Blog\Article'

# Toutes les entités, sans menu (CI, --no-interaction)
php bin/console generate:resource '*' --force

# Écraser les fichiers existants
php bin/console generate:resource Article --force

# Aperçu sans écriture
php bin/console generate:resource Article --preview
```

Sans argument :

- **dans un terminal**, le menu numéroté s'affiche (voir ci-dessous) ;
- **sans terminal** (CI, `--no-interaction`), la commande échoue avec un message explicite —
  jamais de traitement implicite de toutes les entités.

### Menu interactif

```
Sélection de l'entité
----------------------

App\Entity
  [1] User

App\Entity\Blog
  [2] Article
  [3] Comment

App\Entity\Shop
  [4] Order
  [5] Product

  [6] All — toutes les entités (5)

Numéro de votre choix (1-6):
```

Les entités sont regroupées par namespace (ordre alphabétique), numérotées en continu, choix **unique** ; « All » (dernier numéro) traite toutes les entités existantes.

## Options

### Destructrices

| Option            | Effet                                                                                                                                               |
|-------------------|-----------------------------------------------------------------------------------------------------------------------------------------------------|
| `--force` / `-f`  | Écrase les fichiers existants et réinjecte `#[ApiResource]`. Les classes de textes `<Entité>OpenApi` et `ApiDoc` ne sont **jamais** écrasées : seules leurs constantes manquantes y sont ajoutées. |
| `--reinit` / `-r` | Avec `--force` : supprime les dossiers `DTO/<Entité>` et `State/<Entité>` des **seules** entités traitées (confirmation demandée dans un terminal), et retire de ces entités les sous-ressources dont la relation (`toProperty`) n'existe plus. Ne supprime **pas** les classes `<Entité>OpenApi` (textes écrits à la main). |

### Mutuellement exclusives (une seule à la fois)

| Option                    | Effet                                                              |
|---------------------------|--------------------------------------------------------------------|
| `--only-resource` / `-o`  | Injecte `#[ApiResource]` + catalogue de filtres uniquement, aucun autre artefact. |
| `--with-provider` / `-w`  | Mode par défaut + Provider pour `GET {id}`, câblé sur `Get`.       |
| `--toggle-boolean` / `-t` | Un `ToggleDto`/`ToggleProcessor` unique pour tous les booléens.    |
| `--detach-boolean` / `-d` | Un DTO + Processor `PATCH` individuel par booléen.                 |
| `--all` / `-a`            | `#[ApiResource]` libre + tous les artefacts générés mais non liés. |

### Indépendantes

| Option              | Effet                                                                                                                              |
|---------------------|------------------------------------------------------------------------------------------------------------------------------------|
| `--dry-run`         | Simule sans écrire aucun fichier — **entités comprises**.                                                                          |
| `--preview`         | Affiche le code généré dans la console (implique `--dry-run`).                                                                     |
| `--with-tests`      | Génère des tests fonctionnels `ApiTestCase` (paquet `api-platform/test`).                                                          |
| `--sub-resources`   | Sous-ressources pour les relations `OneToMany` (`shortName` propre `{Parent}{Enfant}`, placées après la ressource principale).     |
| `--graphql-filters` | Conservée pour compatibilité : le catalogue de filtres est déjà relié à `QueryCollection`, donc à GraphQL. |
| `--with-mercure`    | Injecte la directive `mercure` (**privée** par défaut : `mercure: ['private' => true]`).                                           |
| `--public`          | Avec `--with-mercure` : `mercure: true` (mises à jour publiées **publiquement**) au lieu de privées. Refusé sans `--with-mercure`. |
| `--with-openapi`    | Génère les squelettes de la documentation OpenAPI (voir [Documentation OpenAPI](#documentation-openapi)) ; complète aussi une ressource déjà générée, **sans** `--force` et sans rien écraser. Sans cette option, la génération est celle de la 2.2. |
| `--copyright-holder` | Titulaire du bloc Copyright pour cette exécution (remplace `copyright.holder`, voir [Bloc Copyright](#bloc-copyright)). |

Sans `--with-mercure`, **aucune** directive `mercure` n'est injectée.

La commande se termine en échec (code 1) si une entité n'a pas pu être traitée ; les autres entités
sont tout de même générées.

### Artefacts générés

| Artefact                               | Opération                                                               |
|----------------------------------------|-------------------------------------------------------------------------|
| `<Entité>CreateDto` + Processor        | `POST` — contraintes `#[Assert\*]` de l'entité recopiées                |
| `<Entité>UpdateDto` + Processor        | `PATCH` partiel — `null` = champ non envoyé (`NotBlank` accepte `null`) |
| `<Entité>ToggleDto` + Processor        | `PATCH /{id}/toggle` (`--toggle-boolean`)                               |
| `<Entité><Champ>Dto` + Processor       | `PATCH /{id}/toggle-<champ>` (`--detach-boolean`)                       |
| `<Entité>Upload<Champ>Dto` + Processor | `PATCH /{id}/<champ>` multipart, pour chaque `#[Vich\UploadableField]`  |
| `<Entité>Provider`                     | `GET /{id}` avec chargement des relations ToOne (`--with-provider`)     |
| `<Entité>Filters`                      | Catalogue de filtres de la collection, REST et GraphQL (voir ci-dessous) |
| `<Entité>OpenApi`                      | Textes OpenAPI de la ressource (`--with-openapi`, voir [Documentation OpenAPI](#documentation-openapi)) |

## Documentation OpenAPI

`--with-openapi` pose les **squelettes** de la documentation OpenAPI : des textes vides, rangés dans des classes de
constantes, et le code qui les référence. Il travaille sur le code tel qu'il est : une ressource générée hier est complétée
sans `--force`, et **rien de déjà rédigé n'est écrasé**. Seuls les constantes, arguments, attributs et fichiers manquants
sont ajoutés ; une seconde exécution ne modifie aucun fichier.

```bash
php bin/console generate:resource '*' --toggle-boolean --with-openapi
```

### Ce qui est généré ou complété

| Où | Quoi |
|----|------|
| `#[ApiResource]` de l'entité | `description: <Entité>OpenApi::RESOURCE_DESC` ; sur chaque opération REST sans `openapi:`, `openapi: new OpenApiOperation(summary: …, description: …)` ; sur chaque opération REST et GraphQL sans `security:`, le rôle requis (voir [Rôles](#rôles)). Une opération complétée s'écrit un argument par ligne, `uriTemplate` d'abord. |
| Champs exposés de l'entité | `#[ApiProperty(description: …, example: …)]` : propriétés publiques ou lues par un accesseur `get`/`is`/`has`, sauf `readable: false` et `#[Ignore]`. Pas d'exemple pour une liste ou une `Collection`. |
| Champs d'un trait ou d'une classe parente | Le même attribut, posé **une seule fois** sur la propriété du trait (ou du parent), avec des textes rangés dans `ApiDoc`. |
| DTO | `#[ApiProperty(description: '')]` (jamais rédigé), ou son absence, devient l'attribut documenté, avec **la même constante** que le champ de l'entité ; `required: true` quand la propriété porte `NotNull` ou `NotBlank` (sans `allowNull: true`). |
| Listes fermées | `openapiContext: ['x-enumDescriptions' => …_CHOICES]`, dont les clés reprennent les constantes de l'`Assert\Choice(choices: [...])`. |
| `OpenApi/<Sous-espace>/<Entité>OpenApi.php` | Créée ou complétée : `RESOURCE_DESC`, `<OP>_SUMMARY` / `<OP>_DESC`, `FIELD_<CHAMP>`, `FIELD_<CHAMP>_EXAMPLE`, `FIELD_<CHAMP>_CHOICES` (seulement les constantes que le code référence). |
| `System/ApiDoc.php` (`openapi.shared_class`) | Créée ou complétée : exemples (UUID, dates, `IRI_PREFIX`), erreurs de la passerelle Developer (401, 403, 429) et de l'API (400, 404, 422), `ERRORS_READ` / `ERRORS_LIST` / `ERRORS_WRITE` / `ERRORS_TOGGLE`, phrases communes (merge-patch, toggle, corbeille, effacement, statut), phrase du rôle requis et champs partagés. |
| `OpenApi/OpenApiFactory.php` | Créé s'il manque : décore `api_platform.openapi.factory` et range les tags par module (`x-tagGroups`), libellés à traduire dans `MODULE_LABELS`. |
| `tests/Architecture/OpenApiDocumentationTest.php` | Créé s'il manque : garde-fou (voir ci-dessous). |

Les `<OP>` suivent les opérations de `#[ApiResource]` :

| `<OP>`                     | Opération                                                                                  |
|----------------------------|--------------------------------------------------------------------------------------------|
| `GET`, `LIST`              | `Get`, `GetCollection`                                                                     |
| `CREATE`, `UPDATE`         | `Post`, `Patch`                                                                            |
| `TOGGLE`                   | `Patch /{id}/toggle` (`--toggle-boolean`)                                                  |
| `<CHAMP>` (`IT_ACTIVE`)    | `Patch` d'un booléen détaché (`--detach-boolean`) : le nom du champ en `MAJUSCULES_SOULIGNÉES` |
| `UPLOAD_<CHAMP>`           | endpoint d'upload multipart                                                                |
| `LIST_BY_<PARENT>`         | liste d'une sous-ressource (`--sub-resources`), déclarée dans la classe de l'entité **enfant** |

Exemple sur une ressource existante :

| `<OP>`                     | Opération                                                                                  |
|----------------------------|--------------------------------------------------------------------------------------------|
| `GET`, `LIST`              | `Get`, `GetCollection` (toujours)                                                          |
| `CREATE`, `UPDATE`         | `Post`, `Patch` (toujours ; nus en `--only-resource` et `--all`)                           |
| `TOGGLE`                   | `Patch /{id}/toggle` (`--toggle-boolean`, au moins un booléen)                             |
| `<CHAMP>` (`IT_ACTIVE`)    | `Patch` d'un booléen détaché (`--detach-boolean`) : le nom du champ en `MAJUSCULES_SOULIGNÉES` |
| `UPLOAD_<CHAMP>`           | endpoint d'upload multipart                                                                |
| `LIST_BY_<PARENT>`         | liste d'une sous-ressource (`--sub-resources`), déclarée dans la classe de l'entité **enfant** |

```php
#[ApiResource(
    description: GenderOpenApi::RESOURCE_DESC,
    operations: [
        new Get(
            openapi: new OpenApiOperation(summary: GenderOpenApi::GET_SUMMARY, description: GenderOpenApi::GET_DESC . ApiDoc::ERRORS_READ . ApiDoc::ROLE_REQUIRED . '`ROLE_GENDER_READ`' . ApiDoc::ROLE_ADMIN),
            security: "is_granted('ROLE_SOCIOLINK_ADMIN') or is_granted('ROLE_GENDER_READ')",
        ),
        new Patch(
            uriTemplate: '/genders/{id}/toggle',
            openapi: new OpenApiOperation(summary: GenderOpenApi::TOGGLE_SUMMARY, description: GenderOpenApi::TOGGLE_DESC . ApiDoc::ERRORS_TOGGLE . ApiDoc::ROLE_REQUIRED . '`ROLE_GENDER_WRITE`' . ApiDoc::ROLE_ADMIN),
            security: "is_granted('ROLE_SOCIOLINK_ADMIN') or is_granted('ROLE_GENDER_WRITE')",
            input: GenderToggleDto::class,
            processor: GenderToggleProcessor::class,
        ),
        /* … */
    ],
    /* … */
)]
class Gender
{
    #[ORM\Column(length: 255, unique: true)]
    #[Assert\NotBlank]
    #[ApiProperty(description: GenderOpenApi::FIELD_HEAD_LINE, example: GenderOpenApi::FIELD_HEAD_LINE_EXAMPLE)]
    protected string|null $headLine = null;
}
```

```php
final class GenderOpenApi
{
    /* Ressource */
    public const string RESOURCE_DESC = '';

    /* Opérations */
    public const string GET_SUMMARY = '';
    public const string GET_DESC = '';
    /* … */

    /* Champs */
    public const string FIELD_ID = '';
    public const mixed FIELD_ID_EXAMPLE = ApiDoc::UUID_EXAMPLE;   // exemple déduit du mapping
    public const string FIELD_HEAD_LINE = '';
    public const mixed FIELD_HEAD_LINE_EXAMPLE = null;            // à rédiger
}
```

Une description d'opération assemble le texte rédigé (`GET_DESC`), les erreurs communes d'`ApiDoc` et la phrase
« Rôle requis : `ROLE_…` ; les jetons administrateur ont tous les droits. ». Les exemples déductibles sont préremplis :
identifiant UUID, date et heure, booléen (`false`), IRI d'une relation vers une ressource
(`ApiDoc::IRI_PREFIX . '/config/genders/' . ApiDoc::UUID_EXAMPLE`) ; les autres valent `null` et restent à rédiger.

`--force` réinjecte le bloc `#[ApiResource]` (les arguments `openapi`/`security` générés sont ensuite reposés) mais
**n'écrase jamais** une classe de textes ; `--reinit` ne la supprime pas. `--dry-run` et `--preview` n'écrivent rien.

### Rôles

Avec `openapi.roles.enabled` (par défaut), chaque opération reçoit `security` :

- `ROLE_<ENTITÉ>_READ` pour `Get`, `GetCollection`, `Query` et `QueryCollection` ;
- `ROLE_<ENTITÉ>_WRITE` pour `Post`, `Patch` (modification, toggle, upload) ;
- `<ENTITÉ>` est le nom court en `MAJUSCULES_SOULIGNÉES` (`LicenceCategory` → `LICENCE_CATEGORY`) ;
- l'expression est `is_granted('<admin>') or is_granted('<rôle>')`, le rôle administrateur (`openapi.roles.admin`) ouvrant
  toutes les opérations.

Un `security` déjà écrit n'est jamais remplacé ; la phrase de la description cite alors le rôle qu'il contrôle.

### Test garde-fou

`OpenApiDocumentationTest` contrôle :

- chaque opération REST porte `openapi` ;
- chaque propriété de DTO et chaque champ exposé d'une ressource porte `#[ApiProperty]`, avec un exemple (sauf liste) ;
- chaque texte des classes `<Entité>OpenApi` et d'`ApiDoc` est rédigé : chaîne non vide, exemple non nul, libellé de
  chaque valeur de liste fermée.

Il écrit la liste des manques dans `var/openapi-documentation-report.txt`. Il est généré avec `DOC_BLOCKING = false` (mode
rapport) : passez-le à `true` quand le rapport est vide, pour qu'un manque fasse échouer la CI.

## Bloc Copyright

Chaque fichier généré (DTO, processeurs, providers, filtres, tests, classes OpenApi, `ApiDoc`, décorateur, garde-fou)
commence par le bloc Copyright du projet, indenté d'une tabulation après `<?php`, avec la date de génération et une
description en français du rôle du fichier. Le bundle sert plusieurs projets : titulaire et auteur se configurent
(`copyright.holder`, `copyright.author`), et `--copyright-holder="…"` remplace le titulaire le temps d'une exécution.
**Sans titulaire, aucun bloc n'est écrit**, et la commande l'annonce (« Bloc Copyright non écrit : titulaire non configuré »).

## Filtres générés

Chaque entité reçoit un **catalogue de filtres** `<Entité>Filters`, classe de l'application qui retourne ses
`QueryParameter` (`#[ApiFilter]`, déprécié depuis API Platform 4.4, n'est jamais généré). Le catalogue est
écrit dans `Filters/<Sous-espace>/` (même sous-espace que l'entité) et l'entité le désigne, sur `GetCollection`
**et** `QueryCollection`, sans déclarer aucun paramètre :

```php
#[ApiResource(
    operations: [
        new Get(/* … */),
        new GetCollection(/* … */, extraProperties: ['collection_filters' => ArticleFilters::class]),
        /* … */
    ],
    graphQlOperations: [new Query(), new QueryCollection(paginationType: 'page', extraProperties: ['collection_filters' => ArticleFilters::class])],
)]
class Article { /* … */ }
```

```php
final class ArticleFilters implements CollectionFiltersInterface
{
    public function parameters(): array
    {
        return [
            'title'  => new QueryParameter(filter: new PartialSearchFilter(), property: 'title'),
            'status' => new StatusParameter(required: true),
            // …
            'order[:property]' => new QueryParameter(filter: new SortFilter(), properties: ['title', 'status']),
        ];
    }
}
```

Une entité sans champ filtrable n'a ni catalogue ni référence. Le catalogue n'est écrit que si l'entité y renvoie :
quand `#[ApiResource]` est déjà présent et que `--force` est absent, aucun catalogue orphelin n'est créé.
Avec `--force`, un catalogue existant est **écrasé** (comme les DTOs) : n'utilisez pas `--force` sur une entité dont le
catalogue a été personnalisé. Une sous-ressource (`--sub-resources`) désigne le catalogue de l'entité **enfant**, généré au
besoin.

#### Ce que l'application doit fournir

Le catalogue, `StatusParameter` et `RealmParameter` appartiennent à l'application : le bundle ne génère que les
catalogues, jamais ces classes. Par défaut (relatif à `root_namespace`, configurable dans `filters.*`) :

| Classe                                   | Rôle                                                                                              |
|------------------------------------------|---------------------------------------------------------------------------------------------------|
| `Filters\CollectionFiltersInterface`     | Contrat des catalogues : `parameters(): array` (`array<string, QueryParameter>`).                 |
| `System\Filter\StatusParameter`          | `QueryParameter` obligatoire (`new StatusParameter(required: true)`) pour un champ `status`.      |
| `System\Filter\RealmParameter`           | `QueryParameter` obligatoire (`new RealmParameter(required: true)`) pour un champ `realm`.        |
| une décoration de `ResourceMetadataCollectionFactoryInterface` | Lit `extraProperties['collection_filters']` de `GetCollection` et `QueryCollection`, instancie le catalogue et le pose comme `parameters` de l'opération. API Platform ne connaît pas cette clé : sans la décoration, les filtres ne s'appliquent pas. |

Un champ nommé `status` produit `StatusParameter`, un champ nommé `realm` (relation ToOne **ou** colonne `uuid`, pour
une API qui référence le Realm d'une autre API) produit `RealmParameter`. Les tests générés ajoutent ces paramètres
obligatoires à chaque requête de collection.

Types de paramètres générés :

| Champ Doctrine                    | Filtre généré                                      | Requête                        |
|-----------------------------------|----------------------------------------------------|--------------------------------|
| `string`, `ascii_string`          | `PartialSearchFilter` (sous-chaîne, sans casse)    | `?name=chai` → `%chai%`        |
| énumération, type personnalisé    | `ExactFilter`                                      | `?kind=draft`                  |
| champ `status`                    | `StatusParameter(required: true)`                  | `?status=STATUS_ACTIVATE`      |
| champ `realm` (ToOne ou `uuid`)   | `RealmParameter(required: true)`                   | `?realm=<uuid>`                |
| `uuid` / `guid` (hors `id`)       | `UuidFilter`                                       | `?reference=<uuid>`            |
| `boolean`                         | `ExactFilter` (schéma booléen)                     | `?active=true`                 |
| `integer`, `float`, `decimal`     | `ChainFilter` (`ExactFilter` + `ComparisonFilter`) | `?price=25` · `?price[gte]=10` |
| date / heure                      | `DateFilter`                                       | `?createdAt[after]=2026-01-01` |
| relation ToOne                    | `IriFilter`                                        | `?author=/api/authors/{uuid}`  |
| relation ToMany, champ nullable   | `ExistsFilter`                                     | `?exists[deletedAt]=true`      |
| tri                               | `SortFilter`                                       | `?order[name]=asc`             |

Exclus de tout filtre : `id`, `text`, `json`, `array`, `simple_array`, `blob`, `binary`, `dateinterval`,
ainsi que les champs listés dans `filters.excluded_fields`. Un champ `text` ou `json` nullable garde son `ExistsFilter`.

Une chaîne est recherchée par sous-chaîne (`LOWER(champ) LIKE LOWER('%valeur%')`, avec `%` et `_`
échappés). Une énumération (colonne `string` avec `enumType`) reste en égalité stricte, car ses valeurs
sont fermées. Un type personnalisé (`phone_number`…) aussi, car sa valeur en base est une conversion de
l'objet PHP. Sur une grande table, une recherche `LIKE '%…%'` ne peut pas utiliser d'index B-tree :
excluez au besoin le champ (`filters.excluded_fields`).

## Configuration

Toutes les clés sont optionnelles ; les valeurs par défaut conviennent à une application Symfony
standard (`App\` dans `src/`). Fichier `config/packages/dev/sociolink_api_resource.yaml` :

```yaml
sociolink_api_resource:
    root_namespace        : App                  # racine PSR-4 du projet
    source_dir            : src                      # dossier des sources, relatif au projet
    entity_namespace      : Entity             # relatif à root_namespace → App\Entity
    dto_namespace         : DTO                   # relatif à root_namespace → App\DTO
    state_namespace       : State               # relatif à root_namespace → App\State
    tests                 :
        namespace: App\Tests\Functional
        directory: tests/Functional
    admin_role            : ROLE_ADMIN               # rôle qui restaure ou écrase toute ressource, et lève un soft-erase
    system_fields         : # champs exclus du CreateDto
        - details
        - status
        - createdAt
        # ...
    update_system_fields  : # champs exclus de l'UpdateDto
        - details
        - createdAt
        # ...
    boolean_special_fields: # booléens à logique soft-delete / soft-erase
        - itDeleted
        - itErased
    custom_types          : # types Doctrine personnalisés → classe PHP hydratée (phone_number est prédéfini)
        money: App\ValueObject\Money
    filters               :
        excluded_fields         : [ ]              # champs exclus des filtres et du tri (ex. createdBy)
        sort_on_to_one_relations: false  # autorise order[author]=asc
        namespace               : Filters # catalogues <Entité>Filters, relatif à root_namespace → App\Filters
        catalogue_interface     : Filters\CollectionFiltersInterface   # contrat des catalogues (à fournir)
        status_parameter        : System\Filter\StatusParameter      # paramètre status obligatoire (à fournir)
        realm_parameter         : System\Filter\RealmParameter       # paramètre realm obligatoire (à fournir)
    openapi               :                          # documentation de --with-openapi (voir « Documentation OpenAPI »)
        namespace   : OpenApi                        # <Entité>OpenApi et OpenApiFactory, relatif à root_namespace → App\OpenApi
        shared_class: System\ApiDoc                  # textes partagés, relatif à root_namespace ou absolu ; créée si absente
        iri_prefix  : /api                           # préfixe des IRI d'exemple, ex. /profile/api derrière la passerelle
        guard_test  :
            namespace: App\Tests\Architecture        # test garde-fou OpenApiDocumentationTest
            directory: tests/Architecture
        roles       :
            enabled: true                            # security et phrase « Rôle requis » sur chaque opération
            admin  : ROLE_SOCIOLINK_ADMIN            # rôle qui ouvre toutes les opérations (null : aucun)
            read   : ROLE_{ENTITY}_READ              # Get, GetCollection, Query, QueryCollection
            write  : ROLE_{ENTITY}_WRITE             # Post, Patch (modification, toggle, upload)
    soft_delete           :                          # auteur de la corbeille et de l'effacement (voir « Corbeille »)
        author_provider: null                        # service de l'auteur courant, ex. App\Security\AuthorProvider ; null : Security
        author_method  : author                      # méthode du service qui renvoie l'auteur
    write_path            :                          # chemin d'écriture commun de l'application (voir « Chemin d'écriture »)
        hydrator       : null                        # create()/update() du DTO vers l'entité, ex. App\State\Support\DtoHydrator
        file_reader    : null                        # require($context, $champ) statique, ex. App\State\Support\UploadedFileReader
        exclusive_flags:
            manager: null                            # enforce($entity, <mode>) après une bascule
            mode   : null                            # ex. App\State\Support\HydrationMode::UPDATE
            field  : itDefault                       # booléen exclusif qui déclenche l'appel
    copyright             :                          # bloc Copyright des fichiers générés (voir « Bloc Copyright »)
        holder: null                                 # ex. SocioLINK SAS ; sans titulaire, aucun bloc
        author: null                                 # ex. Prénom NOM <adresse> ; sans auteur, ligne Author omise
    templates_directory   : null            # gabarits Twig prioritaires (surcharge), relatif au projet ou absolu
```

Pour surcharger un gabarit, copiez-le depuis `templates/` du bundle dans `templates_directory` : les
gabarits absents du dossier de surcharge restent ceux du bundle.

### Corbeille (itDeleted) et écrasement (itErased)
 processeurs de bascule générés appliquent ces règles :

- **mise à la corbeille** (`itDeleted: true`) : `deletedBy` reçoit l'auteur courant ;
- **restauration** (`itDeleted: false`) et **écrasement** (`itErased: true`, après la corbeille) : réservés à l'**auteur de
  la suppression** ou au rôle `admin_role` (`403` sinon) ; une ressource écrasée ne se restaure pas (`422`) ;
- **levée d'un écrasement** (`itErased: false`) : réservée au rôle `admin_role`.
'auteur courant vient du service `soft_delete.author_provider` (méthode `author_method`), injecté dans les processeurs : convient quand `deletedBy` et `erasedBy` sont des identifiants (UUID de profil, par exemple), et la comparaison se sur leur forme texte. Sans service, l'auteur est l'utilisateur de Security, comparé par `getUserIdentifier()` :
`deletedBy` est alors une entité utilisateur.

### Chemin d'écriture (write_path)
 réglage, les processeurs générés recopient eux-mêmes le DTO dans l'entité (réflexion et setters), valident et lisent fichier envoyé dans la requête. Une application qui a son propre chemin d'écriture le déclare, et les processeurs l'appellent :

- `hydrator` : la création appelle `create($dto, new Entité(), $context)`, la modification `update($dto, $entité, $context)` ;
  le service recopie, applique les règles du serveur et valide (en modification partielle, il distingue un champ absent
  d'un champ envoyé à `null`) ;
- `file_reader` : l'envoi de fichier appelle `Classe::require($context, 'champ')`, qui renvoie le fichier ou refuse la requête ;
- `exclusive_flags` : après une bascule, une entité qui porte `field` (`itDefault` par défaut) appelle
  `manager->enforce($entité, mode)`, qui garde un seul élément principal par périmètre.

### Types Doctrine personnalisés

Un type Doctrine standard est converti vers son type PHP (`string`, `int`, `DateTimeImmutable`, `Uuid`…).
Un type inconnu est traité comme une chaîne, et la commande le signale par un avertissement. Or si Doctrine
hydrate ce type en **objet**, un DTO typé `string` fait échouer le setter de l'entité (`TypeError`) :
déclarez alors la classe hydratée dans `custom_types`, et le DTO sera typé et importé en conséquence.

`phone_number` ([odolbeau/phone-number-bundle](https://github.com/odolbeau/phone-number-bundle)) est
**prédéfini** : les DTOs typent le champ en `libphonenumber\PhoneNumber`. Le normaliseur de ce bundle
(activé dès que le Serializer de Symfony est installé) convertit la chaîne JSON reçue
(`"+33612345678"`) en objet, puis le numéro est ressérialisé au format E.164. Les tests générés utilisent
`+33612345678` comme valeur d'exemple. Une entrée de `custom_types` peut redéfinir un type prédéfini.

Pour un autre type objet, le projet doit fournir un dénormaliseur (chaîne JSON → objet), faute de quoi
API Platform rejette la requête.

## Structure des fichiers générés

```
src/
├── DTO/
│   └── Article/
│       ├── ArticleCreateDto.php
│       └── ArticleUpdateDto.php
├── Filters/
│   └── ArticleFilters.php
├── OpenApi/                          (si --with-openapi)
│   ├── ArticleOpenApi.php
│   └── OpenApiFactory.php
├── State/
│   └── Article/
│       ├── ArticleCreateProcessor.php
│       └── ArticleUpdateProcessor.php
└── System/
    └── ApiDoc.php                    (si --with-openapi)

tests/
├── Architecture/
│   └── OpenApiDocumentationTest.php  (si --with-openapi)
└── Functional/
    └── Article/
        └── ArticleApiTest.php        (si --with-tests)
```

## Migrer depuis 1.x

La 2.0 change la forme du code généré ; la commande, ses options et les clés de configuration existantes sont inchangées.

1. **Fournir les classes de support** dans le projet (voir [Ce que l'application doit fournir](#ce-que-lapplication-doit-fournir)) :
   le contrat des catalogues, `StatusParameter`, `RealmParameter` et la décoration qui lit `collection_filters`. Sans elles, le
   code généré ne se charge pas. Leurs noms se règlent par `filters.*` si les défauts ne conviennent pas.
2. **Mettre à jour la contrainte** : `composer require --dev sociolink/api-resource-bundle:^2.0`.
3. **Régénérer** les entités concernées avec `--force` : le bloc `#[ApiResource]` est réécrit (les `parameters: [...]` disparaissent,
   `collection_filters` apparaît), le catalogue `<Entité>Filters` est créé et les imports devenus inutiles sont retirés. Les
   catalogues existants sont écrasés : ne régénérez pas une entité dont le catalogue est personnalisé.
4. Les entités déjà générées en 1.x **continuent de fonctionner** tant qu'elles ne sont pas régénérées : la migration n'est pas
   obligatoire d'un seul bloc.

## Qualité

```bash
composer install
composer check      # PHPStan (niveau 6) puis PHPUnit
```

La suite comprend un test de bout en bout (`tests/Functional`) : le bundle est enregistré dans un
noyau Symfony avec un EntityManager Doctrine réel, la commande est exécutée dans chaque mode, puis
chaque classe générée est chargée et chaque `#[ApiResource]` injecté est instancié avec API
Platform. `SOCIOLINK_E2E_KEEP=1 composer test` conserve le projet généré pour inspection.

Les tests de `tests/Recipe` vérifient aussi que le fichier de configuration de la recette Flex reprend
exactement les valeurs par défaut, et que `flex/` correspond à la recompilation de `recipe/`
(`php recipe/build.php`).

CI GitHub Actions (`.github/workflows/ci.yml`) : PHP 8.5 × Symfony 7.4/8.0/8.1 avec les dépendances
les plus récentes, plus une tâche avec les versions minimales de `composer.json` (`--prefer-lowest`).

## Portage depuis la commande de projet

Ce bundle remplace la commande `generate:resource` qui vivait auparavant dans un projet applicatif (`App\Command\GenerateResource`). Changements de comportement à connaître lors du portage :

- toutes les conventions codées en dur (`App\`, `src/`, `ROLE_ADMIN`, champs système) sont
  désormais dans `GeneratorConfig`, configurables via `sociolink_api_resource.*` ;
- la directive `mercure` n'est **plus injectée par défaut** — utilisez `--with-mercure` pour
  retrouver l'ancien comportement (`mercure: ['private' => true]`) ;
- les tests générés (`--with-tests`) vivent dans `tests/Functional/` et non plus `src/Tests/` ;
- sans argument, un terminal affiche désormais un **menu à choix unique** au lieu de traiter
  toutes les entités ;
- `--reinit` ne supprime plus les dossiers racines `DTO/` et `State/`, seulement ceux des entités traitées.

### Depuis une version antérieure du bundle (`BlackSheep\Symfony\ApiResourceBundle`)

- espace de noms : `SocioLink\ApiResourceBundle` (à mettre à jour dans `config/bundles.php`) ;
- racine de configuration : `sociolink_api_resource` (au lieu de `black_sheep_api_resource`) ;
- alias de commande : `sociolink:api-resource:generate` (au lieu de `black-sheep:api-resource:generate`).

## Licence

Ce projet est distribué sous licence propriétaire (voir [LICENSE](LICENSE)).
Le dépôt est public afin de permettre sa distribution via [Packagist](https://packagist.org/),
mais **aucun droit d'utilisation, de modification ou de redistribution n'est
accordé** en dehors des projets explicitement autorisés par l'auteur.

## Auteur

Xavier Kongolo