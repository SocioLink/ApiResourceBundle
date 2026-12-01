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
	 * Creation Date: 01/12/2026 15:00
	 *
	 * Description: Bloc Copyright écrit en tête de chaque fichier généré (DTO, processeurs, providers, filtres, tests, classes
	 *              OpenApi, ApiDoc, décorateur, test garde-fou), dans la forme exacte des fichiers des projets : commentaire
	 *              indenté d'une tabulation après <?php, année, titulaire, mentions de confidentialité, auteur, date de création
	 *              (moment de la génération) et description en français propre au fichier.
	 *              Titulaire et auteur viennent de la configuration (copyright.holder / copyright.author) ; --copyright-holder
	 *              remplace le titulaire le temps d'une exécution. Sans titulaire, aucun bloc n'est écrit : le bundle sert
	 *              plusieurs projets et ne devine jamais le titulaire.
	 */

	declare(strict_types=1);

	namespace SocioLink\ApiResourceBundle\Source;

	use DateTimeImmutable;
	use DateTimeInterface;

	/**
	 * Produit le bloc Copyright des fichiers générés.
	 *
	 * Service à état (non readonly) : la commande y dépose le titulaire de --copyright-holder avant la génération.
	 *
	 * @internal Réservé à l'usage interne du bundle.
	 */
	final class FileHeader {
		/** Titulaire imposé par --copyright-holder pour l'exécution en cours, ou null. */
		private string|null $holderOverride = null;

		/** Moment de génération figé (tests), ou null pour l'heure courante. */
		private DateTimeInterface|null $frozenAt = null;

		public function __construct(private readonly GeneratorConfig $config) {}

		/**
		 * Remplace le titulaire configuré le temps d'une exécution (option --copyright-holder) ; null rétablit la configuration.
		 */
		public function overrideHolder(string|null $holder): void {
			$this->holderOverride = $holder !== null && trim($holder) !== '' ? trim($holder) : null;
		}

		/**
		 * Fige la date de création écrite dans les blocs (tests reproductibles).
		 */
		public function freezeAt(DateTimeInterface|null $at): void {
			$this->frozenAt = $at;
		}

		/**
		 * Titulaire effectif : celui de --copyright-holder, sinon celui de la configuration, sinon null.
		 */
		public function holder(): string|null {
			return $this->holderOverride ?? $this->config->copyrightHolder;
		}

		/**
		 * Bloc Copyright complet, sans saut de ligne autour, ou chaîne vide si aucun titulaire n'est connu.
		 *
		 * La description est écrite sur une seule ligne, comme dans les fichiers existants des projets.
		 */
		public function block(string $description): string {
			$holder = $this->holder();

			if ($holder === null) {
				return '';
			}

			$at    = $this->frozenAt ?? new DateTimeImmutable();
			$lines = [
				'/*',
				sprintf(' * Copyright (c) %s, %s.', $at->format('Y'), $holder),
				' * All rights reserved.',
				' *',
				' * This source code is proprietary and confidential.',
				' * Unauthorized copying, distribution, modification, publication,',
				' * or use of this source code, in whole or in part, is strictly prohibited',
				' * without the prior written authorization of the copyright owner.',
				' *',
				...($this->config->copyrightAuthor !== null ? [' * Author: ' . $this->config->copyrightAuthor] : []),
				' * Creation Date: ' . $at->format('d/m/Y H:i'),
				' *',
				' * Description: ' . trim((string)preg_replace('/\s+/', ' ', $description)),
				' */',
			];

			return implode("\n", array_map(static fn(string $line): string => "\t" . $line, $lines));
		}

		/**
		 * Forme insérée par les gabarits juste après `<?php` : saut de ligne, bloc, saut de ligne ; chaîne vide sans titulaire.
		 *
		 * Le gabarit s'écrit `<?php` + saut de ligne + `{{ file_header('…') }}` + saut de ligne + `declare(...)` : sans
		 * titulaire, la sortie reste exactement celle d'avant (une ligne vide entre `<?php` et `declare`).
		 */
		public function twigFragment(string $description): string {
			$block = $this->block($description);

			return $block === '' ? '' : "\n" . $block . "\n";
		}
	}
