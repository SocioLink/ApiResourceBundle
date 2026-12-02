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
	 * Creation Date: 02/12/2026
	 *
	 * Description: Tests unitaires de la corbeille dans les processeurs de bascule générés (ProcessorBuilder) : auteur fourni par
	 *              soft_delete.author_provider ou par Security, restauration et écrasement permis à l'auteur de la suppression
	 *              ou à l'administrateur, code PHP valide dans les deux cas.
	 */

	declare(strict_types=1);

	namespace SocioLink\ApiResourceBundle\Tests\Source;

	use PHPUnit\Framework\TestCase;
	use SocioLink\ApiResourceBundle\Source\GeneratorConfig;
	use SocioLink\ApiResourceBundle\Source\ProcessorBuilder;
	use SocioLink\ApiResourceBundle\Source\NamespaceResolver;
	use SocioLink\ApiResourceBundle\Twig\TwigEnvironmentFactory;

	/**
	 * Vérifie le code des processeurs de bascule (toggle et un booléen par processeur) selon la configuration de l'auteur.
	 */
	final class ProcessorBuilderTest extends TestCase {
		/** Booléens d'une entité avec corbeille et effacement */
		private const array BOOLEANS = ['itDefault' => true, 'itDeleted' => true, 'itErased' => true];

		/**
		 * Avec un service d'auteur : il est injecté, fournit deletedBy et erasedBy, et sert à reconnaître l'auteur de la suppression.
		 */
		public function testToggleProcessorUsesConfiguredAuthorProvider(): void {
			$code = $this->builder(new GeneratorConfig('/tmp/project', adminRole: 'ROLE_SOCIOLINK_ADMIN', authorProvider: 'App\Security\AuthorProvider'))
			             ->buildToggleProcessor('App\Entity\Book', 'Book', 'App\State\Book', 'App\DTO\Book', self::BOOLEANS);

			self::assertStringContainsString('use App\Security\AuthorProvider;', $code);
			self::assertStringContainsString('private AuthorProvider $authors,', $code);
			self::assertStringContainsString('$entity->setDeletedBy($this->authors->author());', $code);
			self::assertStringContainsString('$entity->setErasedBy($this->authors->author());', $code);
			self::assertStringContainsString('(string) $this->authors->author() === (string) $deletedBy', $code);
			self::assertStringContainsString('$this->security->isGranted("ROLE_SOCIOLINK_ADMIN")', $code);
			self::assertStringNotContainsString('getUserIdentifier', $code);
			self::assertStringNotContainsString('setDeletedBy($this->security->getUser())', $code);
			self::assertValidPhp($code);
		}

		/**
		 * Sans service d'auteur : comportement historique (utilisateur de Security), avec l'administrateur en plus.
		 */
		public function testToggleProcessorFallsBackToSecurityUser(): void {
			$code = $this->builder(new GeneratorConfig('/tmp/project'))
			             ->buildToggleProcessor('App\Entity\Book', 'Book', 'App\State\Book', 'App\DTO\Book', self::BOOLEANS);

			self::assertStringNotContainsString('$authors', $code);
			self::assertStringContainsString('$entity->setDeletedBy($this->security->getUser());', $code);
			self::assertStringContainsString('$currentUser->getUserIdentifier() === $deletedBy->getUserIdentifier()', $code);
			self::assertStringContainsString('private function isDeleterOrAdmin(Book $entity): bool', $code);
			self::assertValidPhp($code);
		}

		/**
		 * Une entité sans corbeille n'a ni Security, ni service d'auteur, ni contrôle de l'auteur.
		 */
		public function testToggleProcessorWithoutSoftDeleteHasNoAuthorCheck(): void {
			$code = $this->builder(new GeneratorConfig('/tmp/project', authorProvider: 'App\Security\AuthorProvider'))
			             ->buildToggleProcessor('App\Entity\Book', 'Book', 'App\State\Book', 'App\DTO\Book', ['itDefault' => true]);

			self::assertStringNotContainsString('isDeleterOrAdmin', $code);
			self::assertStringNotContainsString('AuthorProvider', $code);
			self::assertValidPhp($code);
		}

		/**
		 * Processeur d'un seul booléen (--detach-boolean) : même contrôle pour itDeleted.
		 */
		public function testSingleBooleanProcessorForItDeleted(): void {
			$code = $this->builder(new GeneratorConfig('/tmp/project', authorProvider: 'App\Security\AuthorProvider', authorMethod: 'current'))
			             ->buildSingleBooleanProcessor('App\Entity\Book', 'Book', 'App\State\Book', 'App\DTO\Book', 'itDeleted', 'ItDeleted');

			self::assertStringContainsString('$entity->setDeletedBy($this->authors->current());', $code);
			self::assertStringContainsString('private function isDeleterOrAdmin(Book $entity): bool', $code);
			self::assertValidPhp($code);
		}

		/**
		 * write_path.hydrator : création et modification passent par l'hydrateur, sans réflexion ni validation dans le processeur.
		 */
		public function testCreateAndUpdateProcessorsDelegateToHydrator(): void {
			$builder = $this->builder(new GeneratorConfig('/tmp/project', hydrator: 'App\State\Support\DtoHydrator'));
			$create  = $builder->buildCreateProcessor('App\Entity\Book', 'Book', 'App\State\Book', 'App\DTO\Book');
			$update  = $builder->buildUpdateProcessor('App\Entity\Book', 'Book', 'App\State\Book', 'App\DTO\Book');

			self::assertStringContainsString('private DtoHydrator $hydrator,', $create);
			self::assertStringContainsString('$entity = $this->hydrator->create($data, new Book(), $context);', $create);
			self::assertStringContainsString('$entity = $this->hydrator->update($data, $entity, $context);', $update);
			foreach ([$create, $update] as $code) {
				self::assertStringContainsString('use App\State\Support\DtoHydrator;', $code);
				self::assertStringNotContainsString('ReflectionObject', $code);
				self::assertStringNotContainsString('ValidatorInterface', $code);
				self::assertValidPhp($code);
			}
		}

		/**
		 * Sans write_path.hydrator : la recopie par réflexion est générée comme avant.
		 */
		public function testCreateProcessorWithoutHydratorKeepsReflection(): void {
			$code = $this->builder(new GeneratorConfig('/tmp/project'))->buildCreateProcessor('App\Entity\Book', 'Book', 'App\State\Book', 'App\DTO\Book');

			self::assertStringContainsString('new ReflectionObject($data)', $code);
			self::assertStringNotContainsString('hydrator', $code);
			self::assertValidPhp($code);
		}

		/**
		 * write_path.exclusive_flags : le manager est appelé après une bascule, seulement pour une entité qui porte le booléen exclusif.
		 */
		public function testToggleProcessorEnforcesExclusiveFlag(): void {
			$config = new GeneratorConfig('/tmp/project', exclusiveFlagManager: 'App\Service\Support\ExclusiveFlagManager', exclusiveFlagMode: 'App\State\Support\HydrationMode::UPDATE');
			$with   = $this->builder($config)->buildToggleProcessor('App\Entity\Book', 'Book', 'App\State\Book', 'App\DTO\Book', self::BOOLEANS);
			$without = $this->builder($config)->buildToggleProcessor('App\Entity\Book', 'Book', 'App\State\Book', 'App\DTO\Book', ['itDeleted' => true]);

			self::assertStringContainsString('use App\Service\Support\ExclusiveFlagManager;', $with);
			self::assertStringContainsString('use App\State\Support\HydrationMode;', $with);
			self::assertStringContainsString('private ExclusiveFlagManager $exclusiveFlags,', $with);
			self::assertStringContainsString('$this->exclusiveFlags->enforce($entity, HydrationMode::UPDATE);', $with);
			self::assertStringNotContainsString('exclusiveFlags', $without);
			self::assertValidPhp($with);
			self::assertValidPhp($without);
		}

		/**
		 * write_path.file_reader : la lecture du fichier est déléguée, sans Request ni UploadedFile dans le processeur.
		 */
		public function testUploadProcessorDelegatesToFileReader(): void {
			$code = $this->builder(new GeneratorConfig('/tmp/project', fileReader: 'App\State\Support\UploadedFileReader'))
			             ->buildUploadProcessor('App\Entity\Book', 'Book', 'App\State\Book', 'App\DTO\Book', ['propSuffix' => 'Cover', 'fieldName' => 'coverFile', 'uriSegment' => 'cover', 'assertFileRaw' => ''], true);

			self::assertStringContainsString('$file = UploadedFileReader::require($context, \'coverFile\');', $code);
			self::assertStringNotContainsString('use Symfony\Component\HttpFoundation\Request;', $code);
			self::assertStringNotContainsString('$request', $code);
			self::assertValidPhp($code);
		}

		/**
		 * Construit le générateur de processeurs avec les gabarits du bundle.
		 */
		private function builder(GeneratorConfig $config): ProcessorBuilder {
			return new ProcessorBuilder(new NamespaceResolver($config), $config, TwigEnvironmentFactory::create(dirname(__DIR__, 2) . '/templates', $config));
		}

		/**
		 * Vérifie que le code généré est du PHP valide (php -l).
		 */
		private static function assertValidPhp(string $code): void {
			$file = tempnam(sys_get_temp_dir(), 'proc') . '.php';
			file_put_contents($file, $code);
			exec(sprintf('%s -l %s', escapeshellarg(PHP_BINARY), escapeshellarg($file)), $lines, $status);
			unlink($file);

			self::assertSame(0, $status, implode("\n", $lines));
		}
	}
