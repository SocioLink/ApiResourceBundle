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
	 * Description: Découverte et validation des entités Doctrine du projet (implémentation de EntityDiscoveryInterface).
	 *              resolveEntityArgument() convertit l'argument de la commande (nom court, sous-espace « Blog\Article » ou
	 *              FQCN, avec ou sans antislash initial) en FQCN, puis vérifie que la classe existe et possède un mapping
	 *              Doctrine.
	 *              discoverAllEntities() parcourt récursivement le dossier des entités déduit de GeneratorConfig, convertit
	 *              chaque fichier en FQCN, ignore les classes non chargeables, non mappées, les superclasses mappées et les
	 *              embarquables, puis retourne la liste triée.
	 *              Une classe mappée dont Doctrine ne peut pas lire les métadonnées (mapping invalide, configuration ou
	 *              DATABASE_URL incorrecte) arrête la commande avec la cause réelle au lieu d'être ignorée.
	 */

	declare(strict_types=1);

	namespace SocioLink\ApiResourceBundle\Source;

	use Throwable;
	use RuntimeException;
	use FilesystemIterator;
	use RecursiveIteratorIterator;
	use RecursiveDirectoryIterator;
	use Doctrine\ORM\EntityManagerInterface;
	use Doctrine\ORM\Mapping\ClassMetadata;
	use Doctrine\ORM\Mapping\ClassMetadataFactory;
	use Symfony\Component\Console\Style\SymfonyStyle;

	/**
	 * Découvre et valide les entités Doctrine du projet.
	 *
	 * L'espace de noms des entités et le dossier des sources proviennent de {@see GeneratorConfig}.
	 * Les superclasses mappées et les classes embarquables sont ignorées : elles ne sont pas des
	 * ressources API et n'ont pas à recevoir d'attribut #[ApiResource].
	 *
	 * @internal Réservé à l'usage interne du bundle.
	 */
	final readonly class EntityDiscovery implements EntityDiscoveryInterface {
		public function __construct(private EntityManagerInterface $entityManager, private GeneratorConfig $config) {}

		/* ── Résolution d'un argument CLI ─── */

		/**
		 * Résout un argument CLI en FQCN d'entité valide.
		 *
		 * Un nom court ('Article', 'Blog\Article') est préfixé par l'espace de noms des entités ;
		 * un FQCN commençant par la racine du projet est utilisé tel quel. La classe doit exister
		 * et posséder un mapping Doctrine.
		 *
		 * @return list<string>|null Liste d'un FQCN, ou null si l'argument est invalide (l'erreur est affichée)
		 */
		public function resolveEntityArgument(string $arg, SymfonyStyle $io): array|null {
			$arg = ltrim($arg, '\\'); /* « \App\Entity\Article » est un FQCN valide */

			if (!str_starts_with($arg, $this->config->rootNamespace . '\\')) {
				$arg = $this->config->entityNamespace . '\\' . $arg;
			}

			if (!class_exists($arg)) {
				$io->error(sprintf('La classe "%s" n\'existe pas.', $arg));

				return null;
			}

			if ($this->metadataFactory()->isTransient($arg)) {
				$io->error(sprintf('"%s" n\'est pas une entité Doctrine (aucun mapping trouvé).', $arg));

				return null;
			}

			$this->loadMetadata($arg);

			return [$arg];
		}

		/* ── Découverte de toutes les entités ─── */

		/**
		 * Découvre toutes les entités du dossier des entités, triées alphabétiquement.
		 *
		 * Un fichier présent mais non autoloadable (erreur de namespace) est ignoré silencieusement
		 * plutôt que de faire échouer la commande.
		 *
		 * @return list<string> Liste de FQCN, vide si le dossier n'existe pas
		 */
		public function discoverAllEntities(SymfonyStyle $io): array {
			$sourceRoot = $this->config->projectDir . '/' . trim($this->config->sourceDir, '/');
			$entityDir  = $sourceRoot . '/' . str_replace('\\', '/', substr($this->config->entityNamespace, strlen($this->config->rootNamespace) + 1));

			if (!is_dir($entityDir)) {
				$io->warning(sprintf('Le répertoire "%s" n\'existe pas.', $entityDir));

				return [];
			}

			$factory  = $this->metadataFactory();
			$iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($entityDir, FilesystemIterator::SKIP_DOTS));
			$entities = [];

			foreach ($iterator as $file) {
				if ($file->getExtension() !== 'php') {
					continue;
				}

				/* Chemin normalisé en « / » (Windows) puis converti en FQCN : {racine}\{chemin relatif sans .php}. */
				$relative = substr(str_replace('\\', '/', $file->getPathname()), strlen($sourceRoot) + 1);
				$fqcn     = $this->config->rootNamespace . '\\' . str_replace('/', '\\', substr($relative, 0, -4));

				if (!class_exists($fqcn)) {
					continue;
				}

				/* Seule une classe sans mapping est écartée ; un mapping illisible arrête la commande (voir loadMetadata()). */
				if ($factory->isTransient($fqcn)) {
					continue; /* pas une entité (classe utilitaire, énumération…) */
				}

				$metadata = $this->loadMetadata($fqcn);

				if ($metadata->isMappedSuperclass || $metadata->isEmbeddedClass) {
					continue;
				}

				$entities[] = $fqcn;
			}

			sort($entities);

			return $entities;
		}

		/* ── Chargement des métadonnées ─── */

		/**
		 * Retourne la fabrique de métadonnées, en rendant explicite l'échec du démarrage de Doctrine.
		 *
		 * L'EntityManager est un service paresseux : il n'est construit qu'ici, avec sa connexion. Une
		 * DATABASE_URL mal formée (variables non définies hors du conteneur, par exemple) échoue donc à cet
		 * endroit, avant toute entité ; le message indique où chercher.
		 *
		 * @throws RuntimeException Si l'EntityManager ne peut pas être construit
		 */
		private function metadataFactory(): ClassMetadataFactory {
			try {
				return $this->entityManager->getMetadataFactory();
			}
			catch (Throwable $e) {
				throw new RuntimeException(sprintf('Doctrine n\'a pas pu démarrer (vérifiez DATABASE_URL et les variables d\'environnement qu\'elle utilise) : %s', $e->getMessage()), 0, $e);
			}
		}

		/**
		 * Charge les métadonnées Doctrine d'une classe mappée, en rendant l'échec explicite.
		 *
		 * La classe est déjà reconnue comme mappée (isTransient() faux) : un échec ici vient donc d'un
		 * mapping invalide ou de la configuration Doctrine (par exemple une DATABASE_URL mal formée parce
		 * que ses variables ne sont pas définies hors du conteneur). L'ignorer ferait croire qu'il n'y a
		 * aucune entité ; on arrête donc la commande avec la cause réelle.
		 *
		 * @param class-string $fqcn
		 *
		 * @return ClassMetadata<object>
		 *
		 * @throws RuntimeException Si Doctrine ne peut pas lire le mapping de la classe
		 */
		private function loadMetadata(string $fqcn): ClassMetadata {
			try {
				return $this->entityManager->getClassMetadata($fqcn);
			}
			catch (Throwable $e) {
				throw new RuntimeException(sprintf('Impossible de lire le mapping Doctrine de "%s" : %s', $fqcn, $e->getMessage()), 0, $e);
			}
		}
	}
