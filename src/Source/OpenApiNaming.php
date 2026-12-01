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
	 * Description: Nommage de la documentation OpenAPI de --with-openapi : clé <OP> d'une opération de #[ApiResource]
	 *              (GET, LIST, CREATE, UPDATE, TOGGLE, booléen détaché, UPLOAD_<CHAMP>, LIST_BY_<PARENT> d'une
	 *              sous-ressource), constantes FIELD_<CHAMP> d'un champ, rôles ROLE_<ENTITÉ>_READ / _WRITE et famille
	 *              d'erreurs de chaque opération. Partagé par le documenteur (qui référence les constantes) et le
	 *              constructeur de classes (qui les déclare) : les deux restent ainsi toujours d'accord.
	 */

	declare(strict_types=1);

	namespace SocioLink\ApiResourceBundle\Source;

	/**
	 * Noms des constantes OpenApi, des rôles et des familles d'erreurs.
	 *
	 * @internal Réservé à l'usage interne du bundle.
	 */
	final readonly class OpenApiNaming {
		/** Classes d'opérations REST d'API Platform et leur clé quand l'opération n'a pas d'uriTemplate propre. */
		private const array REST_KEYS = [
			'ApiPlatform\\Metadata\\Get'           => 'GET',
			'ApiPlatform\\Metadata\\GetCollection' => 'LIST',
			'ApiPlatform\\Metadata\\Post'          => 'CREATE',
			'ApiPlatform\\Metadata\\Patch'         => 'UPDATE',
			'ApiPlatform\\Metadata\\Put'           => 'REPLACE',
			'ApiPlatform\\Metadata\\Delete'        => 'DELETE',
		];

		/** Opérations de lecture (rôle READ, erreurs de lecture) : REST et GraphQL. */
		private const array READ_CLASSES = [
			'ApiPlatform\\Metadata\\Get', 'ApiPlatform\\Metadata\\GetCollection',
			'ApiPlatform\\Metadata\\GraphQl\\Query', 'ApiPlatform\\Metadata\\GraphQl\\QueryCollection',
		];

		/**
		 * Indique si la classe est une opération REST documentable (Get, GetCollection, Post, Patch, Put, Delete).
		 */
		public function isRestOperation(string $operationClass): bool {
			return isset(self::REST_KEYS[ltrim($operationClass, '\\')]);
		}

		/**
		 * Indique si la classe est une opération GraphQL (Query, QueryCollection, Mutation…).
		 */
		public function isGraphQlOperation(string $operationClass): bool {
			return str_starts_with(ltrim($operationClass, '\\'), 'ApiPlatform\\Metadata\\GraphQl\\');
		}

		/**
		 * Clé <OP> d'une opération REST.
		 *
		 * Paramètre $uriTemplate    : uriTemplate propre à l'opération, ou null.
		 * Paramètre $parentName     : nom court du parent pour une sous-ressource (LIST_BY_<PARENT>), ou null.
		 * Paramètre $booleanFields  : noms des booléens de l'entité (segments toggle-<champ> des booléens détachés).
		 * Paramètre $uploadSegments : segment d'URI d'upload → suffixe de propriété (ex. 'image' → 'Image').
		 *
		 * Exemples : Get → GET ; Patch sans uriTemplate → UPDATE ; Patch '/genders/{id}/toggle' → TOGGLE ;
		 * Patch '/articles/{id}/toggle-it-active' → IT_ACTIVE ; Patch '/articles/{id}/image' → UPLOAD_IMAGE.
		 *
		 * @param list<string>          $booleanFields
		 * @param array<string, string> $uploadSegments
		 */
		public function operationKey(string $operationClass, string|null $uriTemplate, string|null $parentName, array $booleanFields, array $uploadSegments): string {
			$operationClass = ltrim($operationClass, '\\');
			$key            = self::REST_KEYS[$operationClass] ?? $this->snakeUpper(substr($operationClass, (int)strrpos($operationClass, '\\') + 1));

			if ($parentName !== null && $key === 'LIST') {
				return $this->subResourceKey($parentName);
			}

			if ($uriTemplate === null || $parentName !== null) {
				return $key;
			}

			/* Dernier segment littéral de l'uriTemplate : '/genders/{id}/toggle' → 'toggle' ; '/genders' ou '/genders/{id}' → aucun. */
			$segment = basename(rtrim($uriTemplate, '/'));

			if ($segment === '' || str_starts_with($segment, '{') || in_array($key, ['GET', 'LIST', 'CREATE'], true)) {
				return $key;
			}

			if ($segment === 'toggle') {
				return 'TOGGLE';
			}

			if (isset($uploadSegments[$segment])) {
				return $this->uploadKey($uploadSegments[$segment]);
			}

			foreach ($booleanFields as $fieldName) {
				if ($this->toggleSegment($fieldName) === $segment) {
					return $this->booleanKey($fieldName);
				}
			}

			return $key . '_' . $this->snakeUpper($segment);
		}

		/**
		 * Indique si une opération est une lecture (rôle READ) : Get, GetCollection, Query, QueryCollection.
		 */
		public function isRead(string $operationClass): bool {
			return in_array(ltrim($operationClass, '\\'), self::READ_CLASSES, true);
		}

		/**
		 * Famille d'erreurs d'une opération : nom de la constante d'ApiDoc concaténée à sa description.
		 *
		 * GET → ERRORS_READ ; LIST et LIST_BY_* → ERRORS_LIST ; TOGGLE et booléens détachés → ERRORS_TOGGLE ;
		 * le reste (création, modification, upload…) → ERRORS_WRITE.
		 *
		 * @param list<string> $booleanFields Noms des booléens de l'entité (clés des booléens détachés)
		 */
		public function errorsConstant(string $key, array $booleanFields): string {
			$booleanKeys = array_map($this->booleanKey(...), $booleanFields);

			return match (true) {
				$key === 'GET'                                          => 'ERRORS_READ',
				$key === 'LIST' || str_starts_with($key, 'LIST_BY_')    => 'ERRORS_LIST',
				$key === 'TOGGLE' || in_array($key, $booleanKeys, true) => 'ERRORS_TOGGLE',
				default                                                 => 'ERRORS_WRITE',
			};
		}

		/** Clé d'un booléen détaché : le nom du champ en MAJUSCULES_SOULIGNÉES (itActive → IT_ACTIVE). */
		public function booleanKey(string $fieldName): string {
			return $this->snakeUpper($fieldName);
		}

		/** Clé d'un endpoint d'upload : UPLOAD_ suivi du suffixe de la propriété (Image → UPLOAD_IMAGE). */
		public function uploadKey(string $propSuffix): string {
			return 'UPLOAD_' . $this->snakeUpper($propSuffix);
		}

		/** Clé de la liste d'une sous-ressource, déclarée dans la classe de l'enfant (parent Article → LIST_BY_ARTICLE). */
		public function subResourceKey(string $parentName): string {
			return 'LIST_BY_' . $this->snakeUpper($parentName);
		}

		/** Constante de la description d'un champ (alpha2 → FIELD_ALPHA2, createdAt → FIELD_CREATED_AT). */
		public function fieldKey(string $fieldName): string {
			return 'FIELD_' . $this->snakeUpper($fieldName);
		}

		/**
		 * Rôle d'une entité tiré d'un modèle : {ENTITY} devient le nom court en MAJUSCULES_SOULIGNÉES.
		 *
		 * Exemple : ('ROLE_{ENTITY}_READ', 'LicenceCategory') → 'ROLE_LICENCE_CATEGORY_READ'
		 */
		public function role(string $pattern, string $entityShortName): string {
			return str_replace('{ENTITY}', $this->snakeUpper($entityShortName), $pattern);
		}

		/** MAJUSCULES_SOULIGNÉES depuis camelCase, PascalCase, kebab-case ou snake_case. */
		public function snakeUpper(string $name): string {
			return strtoupper((string)preg_replace('/(?<!^)(?<![_-])[A-Z]/', '_$0', str_replace('-', '_', $name)));
		}

		/* Segment d'URI d'un booléen détaché (itActive → toggle-it-active), identique à NamespaceResolver::toggleUriSegment(). */
		private function toggleSegment(string $fieldName): string {
			return 'toggle-' . strtolower((string)preg_replace('/(?<!^)[A-Z]/', '-$0', str_replace('_', '-', $fieldName)));
		}
	}
