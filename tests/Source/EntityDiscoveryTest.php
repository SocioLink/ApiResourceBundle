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
	 * Creation Date: 01/12/2026 13:30
	 *
	 * Description: Tests unitaires de EntityDiscovery : une classe sans mapping est écartée sans bruit, mais un échec de
	 *              lecture des métadonnées d'une classe mappée (mapping invalide, DATABASE_URL mal formée…) arrête la
	 *              commande avec la cause réelle au lieu de produire un faux « aucune entité trouvée ». Un EntityManager qui
	 *              ne démarre pas (connexion mal configurée) est signalé comme tel.
	 *              Le dossier src/Console du bundle sert de faux dossier d'entités : ses classes sont chargeables.
	 */

	declare(strict_types=1);

	namespace SocioLink\ApiResourceBundle\Tests\Source;

	use RuntimeException;
	use PHPUnit\Framework\TestCase;
	use Doctrine\ORM\EntityManagerInterface;
	use Doctrine\ORM\Mapping\ClassMetadata;
	use Doctrine\ORM\Mapping\ClassMetadataFactory;
	use SocioLink\ApiResourceBundle\Console\EntitySelector;
	use SocioLink\ApiResourceBundle\Console\SummaryPrinter;
	use SocioLink\ApiResourceBundle\Source\EntityDiscovery;
	use SocioLink\ApiResourceBundle\Source\GeneratorConfig;
	use Symfony\Component\Console\Input\ArrayInput;
	use Symfony\Component\Console\Output\BufferedOutput;
	use Symfony\Component\Console\Style\SymfonyStyle;

	/**
	 * Vérifie le tri entre classes non mappées (ignorées) et métadonnées illisibles (erreur explicite).
	 */
	final class EntityDiscoveryTest extends TestCase {
		/** Mapping simulé : EntitySelector et SummaryPrinter sont « mappées », les autres classes de src/Console non. */
		private const array MAPPED = [EntitySelector::class, SummaryPrinter::class];

		/**
		 * Construit la découverte sur src/Console, avec une fabrique de métadonnées simulée.
		 *
		 * @param class-string|null $failing Classe mappée dont la lecture des métadonnées échoue, ou null
		 */
		private function discovery(string|null $failing = null): EntityDiscovery {
			$factory = $this->createStub(ClassMetadataFactory::class);
			$factory->method('isTransient')->willReturnCallback(static fn(string $class): bool => !in_array($class, self::MAPPED, true));

			$entityManager = $this->createStub(EntityManagerInterface::class);
			$entityManager->method('getMetadataFactory')->willReturn($factory);
			$entityManager->method('getClassMetadata')->willReturnCallback(
				static function (string $class) use ($failing): ClassMetadata {
					if ($class === $failing) {
						throw new \InvalidArgumentException('Malformed database connection URL');
					}

					return new ClassMetadata($class);
				}
			);

			$config = new GeneratorConfig(dirname(__DIR__, 2), rootNamespace: 'SocioLink\\ApiResourceBundle', entityNamespace: 'Console');

			return new EntityDiscovery($entityManager, $config);
		}

		/**
		 * Console de test dont la sortie est conservée en mémoire.
		 */
		private function io(): SymfonyStyle {
			return new SymfonyStyle(new ArrayInput([]), new BufferedOutput());
		}

		/**
		 * Seules les classes mappées sont retenues ; les classes sans mapping sont écartées sans erreur.
		 */
		public function testDiscoverySkipsUnmappedClasses(): void {
			$this->assertSame([EntitySelector::class, SummaryPrinter::class], $this->discovery()->discoverAllEntities($this->io()));
		}

		/**
		 * Un échec de lecture des métadonnées d'une classe mappée remonte avec la classe et la cause d'origine.
		 */
		public function testDiscoveryReportsUnreadableMetadata(): void {
			$this->expectException(RuntimeException::class);
			$this->expectExceptionMessage(sprintf('Impossible de lire le mapping Doctrine de "%s" : Malformed database connection URL', SummaryPrinter::class));

			$this->discovery(SummaryPrinter::class)->discoverAllEntities($this->io());
		}

		/**
		 * Un EntityManager qui ne peut pas être construit (DATABASE_URL mal formée) donne une erreur qui pointe vers
		 * la configuration Doctrine, et non un faux « aucune entité trouvée ».
		 */
		public function testDiscoveryReportsBrokenEntityManager(): void {
			$entityManager = $this->createStub(EntityManagerInterface::class);
			$entityManager->method('getMetadataFactory')->willThrowException(new \InvalidArgumentException('Malformed parameter "url".'));

			$config = new GeneratorConfig(dirname(__DIR__, 2), rootNamespace: 'SocioLink\\ApiResourceBundle', entityNamespace: 'Console');

			$this->expectException(RuntimeException::class);
			$this->expectExceptionMessage('Doctrine n\'a pas pu démarrer (vérifiez DATABASE_URL et les variables d\'environnement qu\'elle utilise) : Malformed parameter "url".');

			new EntityDiscovery($entityManager, $config)->discoverAllEntities($this->io());
		}

		/**
		 * Une classe nommée mais sans mapping est refusée avec un message, sans exception.
		 */
		public function testArgumentWithoutMappingIsRejected(): void {
			$this->assertNull($this->discovery()->resolveEntityArgument('GenerationOptionsFactory', $this->io()));
		}

		/**
		 * Une classe nommée et mappée dont les métadonnées sont illisibles remonte la cause réelle.
		 */
		public function testArgumentWithUnreadableMetadataReportsCause(): void {
			$this->expectException(RuntimeException::class);
			$this->expectExceptionMessage('Malformed database connection URL');

			$this->discovery(EntitySelector::class)->resolveEntityArgument('EntitySelector', $this->io());
		}
	}
