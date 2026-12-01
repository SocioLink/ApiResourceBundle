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
	 * Creation Date: 01/12/2026 18:05
	 *
	 * Description: Tests unitaires du nommage de la documentation OpenAPI (OpenApiNaming) : clé de chaque opération selon sa
	 *              classe et son uriTemplate (toggle, booléen détaché, upload, sous-ressource), rôles ROLE_<ENTITÉ>_READ /
	 *              _WRITE de la convention SocioLink, famille d'erreurs et constantes de champ.
	 */

	declare(strict_types=1);

	namespace SocioLink\ApiResourceBundle\Tests\Source;

	use PHPUnit\Framework\TestCase;
	use PHPUnit\Framework\Attributes\DataProvider;
	use SocioLink\ApiResourceBundle\Source\OpenApiNaming;

	/**
	 * Vérifie les noms des constantes, des rôles et des familles d'erreurs.
	 */
	final class OpenApiNamingTest extends TestCase {
		/**
		 * @return iterable<string, array{string, string|null, string|null, string}>
		 */
		public static function operations(): iterable {
			yield 'Get'                 => ['ApiPlatform\Metadata\Get', null, null, 'GET'];
			yield 'GetCollection'       => ['ApiPlatform\Metadata\GetCollection', null, null, 'LIST'];
			yield 'Post'                => ['ApiPlatform\Metadata\Post', null, null, 'CREATE'];
			yield 'Patch'               => ['ApiPlatform\Metadata\Patch', null, null, 'UPDATE'];
			yield 'Patch {id}'          => ['ApiPlatform\Metadata\Patch', '/genders/{id}', null, 'UPDATE'];
			yield 'toggle'              => ['ApiPlatform\Metadata\Patch', '/genders/{id}/toggle', null, 'TOGGLE'];
			yield 'booléen détaché'     => ['ApiPlatform\Metadata\Patch', '/authors/{id}/toggle-it-active', null, 'IT_ACTIVE'];
			yield 'upload'              => ['ApiPlatform\Metadata\Patch', '/profiles/{id}/avatar', null, 'UPLOAD_AVATAR'];
			yield 'segment inconnu'     => ['ApiPlatform\Metadata\Patch', '/profiles/{id}/merge', null, 'UPDATE_MERGE'];
			yield 'sous-ressource'      => ['ApiPlatform\Metadata\GetCollection', '/articles/{articlesId}/comments', 'Article', 'LIST_BY_ARTICLE'];
			yield 'Get sous un préfixe' => ['\ApiPlatform\Metadata\Get', '/genders/{id}', null, 'GET'];
		}

		#[DataProvider('operations')]
		public function testOperationKey(string $class, string|null $uriTemplate, string|null $parent, string $expected): void {
			$this->assertSame($expected, new OpenApiNaming()->operationKey($class, $uriTemplate, $parent, ['itActive'], ['avatar' => 'Avatar']));
		}

		public function testRolesFollowTheConvention(): void {
			$naming = new OpenApiNaming();

			$this->assertSame('ROLE_COUNTRY_READ', $naming->role('ROLE_{ENTITY}_READ', 'Country'));
			$this->assertSame('ROLE_LICENCE_CATEGORY_WRITE', $naming->role('ROLE_{ENTITY}_WRITE', 'LicenceCategory'));
			$this->assertSame('ROLE_TRIBE_SPACE_READ', $naming->role('ROLE_{ENTITY}_READ', 'TribeSpace'));
			$this->assertTrue($naming->isRead('ApiPlatform\Metadata\GraphQl\QueryCollection'));
			$this->assertFalse($naming->isRead('ApiPlatform\Metadata\Patch'));
		}

		public function testErrorsFamilies(): void {
			$naming = new OpenApiNaming();

			$this->assertSame('ERRORS_READ', $naming->errorsConstant('GET', []));
			$this->assertSame('ERRORS_LIST', $naming->errorsConstant('LIST_BY_ARTICLE', []));
			$this->assertSame('ERRORS_TOGGLE', $naming->errorsConstant('TOGGLE', []));
			$this->assertSame('ERRORS_TOGGLE', $naming->errorsConstant('IT_ACTIVE', ['itActive']));
			$this->assertSame('ERRORS_WRITE', $naming->errorsConstant('UPLOAD_AVATAR', ['itActive']));
		}

		public function testFieldKey(): void {
			$this->assertSame('FIELD_ALPHA2', new OpenApiNaming()->fieldKey('alpha2'));
			$this->assertSame('FIELD_CREATED_AT', new OpenApiNaming()->fieldKey('createdAt'));
		}
	}
