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
	 * Creation Date: 01/12/2026 18:00
	 *
	 * Description: Tests unitaires du bloc Copyright des fichiers générés (FileHeader) : forme exacte des fichiers des projets,
	 *              aucun bloc sans titulaire, ligne Author omise sans auteur, titulaire remplacé par --copyright-holder, et
	 *              fragment inséré par les gabarits (sortie inchangée sans titulaire).
	 */

	declare(strict_types=1);

	namespace SocioLink\ApiResourceBundle\Tests\Source;

	use DateTimeImmutable;
	use PHPUnit\Framework\TestCase;
	use SocioLink\ApiResourceBundle\Source\FileHeader;
	use SocioLink\ApiResourceBundle\Source\GeneratorConfig;

	/**
	 * Vérifie la forme du bloc Copyright et les règles de choix du titulaire.
	 */
	final class FileHeaderTest extends TestCase {
		private function header(string|null $holder, string|null $author = 'Xavier KONGOLO <xsompwe@gmail.com>'): FileHeader {
			$header = new FileHeader(new GeneratorConfig('/tmp/project', copyrightHolder: $holder, copyrightAuthor: $author));
			$header->freezeAt(new DateTimeImmutable('2026-12-01 09:05'));

			return $header;
		}

		public function testBlockHasTheExactFormOfTheProjectFiles(): void {
			$expected = implode("\n", [
				"\t/*",
				"\t * Copyright (c) 2026, SocioLINK SAS.",
				"\t * All rights reserved.",
				"\t *",
				"\t * This source code is proprietary and confidential.",
				"\t * Unauthorized copying, distribution, modification, publication,",
				"\t * or use of this source code, in whole or in part, is strictly prohibited",
				"\t * without the prior written authorization of the copyright owner.",
				"\t *",
				"\t * Author: Xavier KONGOLO <xsompwe@gmail.com>",
				"\t * Creation Date: 01/12/2026 09:05",
				"\t *",
				"\t * Description: DTO de création de la ressource Gender",
				"\t */",
			]);

			$this->assertSame($expected, $this->header('SocioLINK SAS')->block("DTO de création\n  de la ressource Gender"));
		}

		public function testNoHolderMeansNoBlockAndAnUnchangedTemplateOutput(): void {
			$header = $this->header(null);

			$this->assertNull($header->holder());
			$this->assertSame('', $header->block('Description'));
			$this->assertSame('', $header->twigFragment('Description'));
		}

		public function testAuthorLineIsOmittedWithoutAuthor(): void {
			$this->assertStringNotContainsString('Author:', $this->header('Injobyte SAS', null)->block('Description'));
		}

		public function testCopyrightHolderOptionOverridesTheConfiguration(): void {
			$header = $this->header('SocioLINK SAS');
			$header->overrideHolder('Injobyte SAS');

			$this->assertStringContainsString('Copyright (c) 2026, Injobyte SAS.', $header->block('Description'));

			$header->overrideHolder(null);
			$this->assertSame('SocioLINK SAS', $header->holder());
		}

		public function testTwigFragmentSurroundsTheBlockWithLineBreaks(): void {
			$fragment = $this->header('SocioLINK SAS')->twigFragment('Description');

			$this->assertStringStartsWith("\n\t/*\n", $fragment);
			$this->assertStringEndsWith("\n\t */\n", $fragment);
		}
	}
