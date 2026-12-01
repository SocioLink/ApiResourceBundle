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
	 * Creation Date: 01/12/2026 18:10
	 *
	 * Description: Tests unitaires de l'éditeur de code PHP par positions (PhpSourceEditor) : ajout d'imports manquants sans
	 *              doublon et dans l'indentation du fichier, remplacements multiples, détection des commentaires, expression
	 *              autonome d'une valeur de liste fermée (constante en FQCN absolu, self:: résolu, littéral tel quel).
	 */

	declare(strict_types=1);

	namespace SocioLink\ApiResourceBundle\Tests\Source;

	use PhpParser\Node\Expr\Array_;
	use PhpParser\NodeFinder;
	use PHPUnit\Framework\TestCase;
	use SocioLink\ApiResourceBundle\Source\PhpSourceEditor;

	/**
	 * Vérifie les retouches chirurgicales d'un fichier PHP.
	 */
	final class PhpSourceEditorTest extends TestCase {
		public function testAddUsesAppendsOnlyMissingImportsWithTheFileIndentation(): void {
			$source = "<?php\r\n\r\n\tnamespace App\\Entity;\r\n\r\n\tuse ApiPlatform\\Metadata\\Get;\r\n\r\n\tclass Tag {}\r\n";
			$result = new PhpSourceEditor()->addUses($source, ['ApiPlatform\Metadata\Get', 'ApiPlatform\OpenApi\Model\Operation as OpenApiOperation', 'App\System\ApiDoc']);

			$this->assertSame("<?php\r\n\r\n\tnamespace App\\Entity;\r\n\r\n\tuse ApiPlatform\\Metadata\\Get;\r\n\tuse ApiPlatform\\OpenApi\\Model\\Operation as OpenApiOperation;\r\n\tuse App\\System\\ApiDoc;\r\n\r\n\tclass Tag {}\r\n", $result);
			$this->assertSame($result, new PhpSourceEditor()->addUses($result, ['App\System\ApiDoc']), 'Un import présent n\'est pas répété.');
		}

		public function testAddUsesWithoutAnyImportGoesAfterTheNamespace(): void {
			$this->assertSame("<?php\nnamespace App;\n\nuse App\\System\\ApiDoc;\nclass A {}\n", new PhpSourceEditor()->addUses("<?php\nnamespace App;\nclass A {}\n", ['App\System\ApiDoc']));
		}

		public function testApplyReplacesFromTheEnd(): void {
			$this->assertSame('a-X-c-Y', new PhpSourceEditor()->apply('a-b-c-d', [[2, 3, 'X'], [6, 7, 'Y']]));
		}

		public function testContainsCommentIgnoresStrings(): void {
			$editor = new PhpSourceEditor();

			$this->assertFalse($editor->containsComment("['// pas un commentaire']"));
			$this->assertTrue($editor->containsComment("[\n// un commentaire\nnew Get()]"));
		}

		public function testPortableExpressionOfChoices(): void {
			$source = "<?php\nnamespace App\\Entity;\nuse App\\System\\Core;\nclass Tag { const A = 'a'; public \$x = [Core::STATUS_ACTIVATE, self::A, 'lit', 3, PHP_EOL]; }\n";
			$editor = new PhpSourceEditor();
			$array  = new NodeFinder()->findFirstInstanceOf($editor->parse($source) ?? [], Array_::class);

			$this->assertInstanceOf(Array_::class, $array);
			$this->assertSame(
				['\App\System\Core::STATUS_ACTIVATE', '\App\Entity\Tag::A', "'lit'", '3', null],
				array_map(static fn($item): string|null => $editor->portableExpression($source, $item->value, 'App\Entity\Tag'), $array->items),
			);
		}
	}
