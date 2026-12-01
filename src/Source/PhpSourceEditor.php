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
	 * Creation Date: 01/12/2026 15:30
	 *
	 * Description: Outils de retouche chirurgicale d'un fichier PHP existant, pour --with-openapi : analyse par nikic/php-parser
	 *              (noms résolus, positions exactes des nœuds), extraction du texte d'un nœud, indentation d'une ligne et unité
	 *              d'indentation du fichier, application d'une série de remplacements par positions, ajout d'imports `use`
	 *              manquants, recherche d'une classe, d'une propriété ou d'un attribut.
	 *              Rien n'est réimprimé : seuls les morceaux modifiés changent, le reste du fichier (mise en forme, commentaires,
	 *              fins de ligne) reste intact.
	 */

	declare(strict_types=1);

	namespace SocioLink\ApiResourceBundle\Source;

	use PhpParser\Node;
	use PhpParser\Error;
	use PhpParser\Parser;
	use PhpParser\NodeFinder;
	use PhpParser\ParserFactory;
	use PhpParser\NodeTraverser;
	use PhpParser\Node\Stmt\Use_;
	use PhpParser\Node\Attribute;
	use PhpParser\Node\Stmt\Property;
	use PhpParser\Node\Stmt\ClassLike;
	use PhpParser\Node\AttributeGroup;
	use PhpParser\NodeVisitor\NameResolver;

	/**
	 * Retouche un fichier PHP par positions, sans le réimprimer.
	 *
	 * @internal Réservé à l'usage interne du bundle.
	 */
	final class PhpSourceEditor {
		private Parser|null $parser = null;

		private readonly NodeFinder $finder;

		public function __construct() {
			$this->finder = new NodeFinder();
		}

		/* ── Analyse ─── */

		/**
		 * Analyse un code source ; les noms de classes sont résolus en FQCN (positions d'origine conservées).
		 *
		 * @return list<Node\Stmt>|null Instructions, ou null si le code est illisible
		 */
		public function parse(string $source): array|null {
			$this->parser ??= new ParserFactory()->createForNewestSupportedVersion();

			try {
				$stmts = $this->parser->parse($source);
			}
			catch (Error) {
				return null;
			}

			/** @var list<Node\Stmt> */
			return new NodeTraverser(new NameResolver())->traverse($stmts ?? []);
		}

		/**
		 * Première classe, interface ou trait de ce nom court déclaré dans les instructions.
		 *
		 * @param list<Node\Stmt> $stmts
		 */
		public function findClassLike(array $stmts, string $shortName): ClassLike|null {
			$found = $this->finder->findFirst($stmts, static fn(Node $node): bool => $node instanceof ClassLike && $node->name?->toString() === $shortName);

			return $found instanceof ClassLike ? $found : null;
		}

		/**
		 * Déclaration de la propriété $name dans une classe ou un trait (déclaration à une seule propriété seulement).
		 */
		public function findProperty(ClassLike $class, string $name): Property|null {
			foreach ($class->getProperties() as $property) {
				if (count($property->props) === 1 && $property->props[0]->name->toString() === $name) {
					return $property;
				}
			}

			return null;
		}

		/**
		 * Attribut d'une classe FQCN porté par un nœud, avec son groupe `#[...]`.
		 *
		 * @return array{AttributeGroup, Attribute}|null
		 */
		public function findAttribute(Node $node, string $fqcn): array|null {
			foreach ($node->attrGroups ?? [] as $group) {
				foreach ($group->attrs as $attribute) {
					if (ltrim($attribute->name->toString(), '\\') === $fqcn) {
						return [$group, $attribute];
					}
				}
			}

			return null;
		}

		/**
		 * Tous les attributs d'une classe FQCN portés par un nœud (attribut répétable : plusieurs #[ApiResource]).
		 *
		 * @return list<Attribute>
		 */
		public function findAttributes(Node $node, string $fqcn): array {
			$attributes = [];

			foreach ($node->attrGroups ?? [] as $group) {
				foreach ($group->attrs as $attribute) {
					if (ltrim($attribute->name->toString(), '\\') === $fqcn) {
						$attributes[] = $attribute;
					}
				}
			}

			return $attributes;
		}

		/**
		 * Argument nommé d'un appel (attribut ou `new`), ou null.
		 *
		 * @param array<Node\Arg|Node\VariadicPlaceholder> $args
		 */
		public function namedArg(array $args, string $name): Node\Arg|null {
			foreach ($args as $arg) {
				if ($arg instanceof Node\Arg && $arg->name?->toString() === $name) {
					return $arg;
				}
			}

			return null;
		}

		/* ── Texte et positions ─── */

		/** Texte source exact d'un nœud. */
		public function text(string $source, Node $node): string {
			return substr($source, $node->getStartFilePos(), $node->getEndFilePos() - $node->getStartFilePos() + 1);
		}

		/** Indentation (espaces et tabulations de tête) de la ligne qui contient la position. */
		public function lineIndent(string $source, int $position): string {
			$lineStart = $this->lineStart($source, $position);

			preg_match('/^[ \t]*/', substr($source, $lineStart), $match);

			return $match[0];
		}

		/** Position du début de la ligne qui contient la position. */
		public function lineStart(string $source, int $position): int {
			$newline = strrpos(substr($source, 0, $position), "\n");

			return $newline === false ? 0 : $newline + 1;
		}

		/** Indique si la position est la première chose de sa ligne (seule de l'indentation la précède). */
		public function startsLine(string $source, int $position): bool {
			return trim(substr($source, $this->lineStart($source, $position), $position - $this->lineStart($source, $position))) === '';
		}

		/** Unité d'indentation du fichier : une tabulation si une ligne commence par une tabulation, sinon quatre espaces. */
		public function indentUnit(string $source): string {
			return preg_match('/^\t/m', $source) === 1 ? "\t" : '    ';
		}

		/** Fin de ligne du fichier (CRLF ou LF). */
		public function eol(string $source): string {
			return str_contains($source, "\r\n") ? "\r\n" : "\n";
		}

		/**
		 * Indique si le texte contient un commentaire (jeton T_COMMENT ou T_DOC_COMMENT), chaînes exclues.
		 */
		public function containsComment(string $code): bool {
			foreach (token_get_all('<?php ' . $code) as $token) {
				if (is_array($token) && in_array($token[0], [T_COMMENT, T_DOC_COMMENT], true)) {
					return true;
				}
			}

			return false;
		}

		/**
		 * Applique des remplacements [début, fin exclue, texte] ; ils ne doivent pas se chevaucher.
		 *
		 * @param list<array{int, int, string}> $edits
		 */
		public function apply(string $source, array $edits): string {
			usort($edits, static fn(array $a, array $b): int => $b[0] <=> $a[0]); /* de la fin vers le début : les positions restent valides */

			foreach ($edits as [$start, $end, $text]) {
				$source = substr($source, 0, $start) . $text . substr($source, $end);
			}

			return $source;
		}

		/* ── Imports ─── */

		/**
		 * Ajoute les imports manquants (« Fqcn » ou « Fqcn as Alias ») après le dernier `use` de classe, à défaut après
		 * la ligne `namespace`. Un import déjà présent (même classe et même alias) n'est pas répété.
		 *
		 * @param list<string> $imports
		 */
		public function addUses(string $source, array $imports): string {
			$stmts = $this->parse($source);

			if ($stmts === null) {
				return $source;
			}

			$existing = [];
			$lastUse  = null;

			foreach ($this->finder->findInstanceOf($stmts, Use_::class) as $use) {
				if ($use->type !== Use_::TYPE_NORMAL) {
					continue;
				}

				$lastUse = $use;

				foreach ($use->uses as $item) {
					$existing[] = strtolower($item->name->toString() . ($item->alias !== null ? ' as ' . $item->alias->toString() : ''));
				}
			}

			$missing = array_values(array_filter(array_unique($imports), static fn(string $import): bool => !in_array(strtolower(ltrim($import, '\\')), $existing, true)));

			if ($missing === []) {
				return $source;
			}

			$eol = $this->eol($source);

			if ($lastUse !== null) {
				$indent = $this->lineIndent($source, $lastUse->getStartFilePos());
				$at     = $lastUse->getEndFilePos() + 1;
				$text   = implode('', array_map(static fn(string $import): string => $eol . $indent . 'use ' . ltrim($import, '\\') . ';', $missing));

				return substr($source, 0, $at) . $text . substr($source, $at);
			}

			if (preg_match('/^([ \t]*)namespace\s+[^;{]+;/m', $source, $namespace, PREG_OFFSET_CAPTURE) !== 1) {
				return $source;
			}

			$at   = $namespace[0][1] + strlen($namespace[0][0]);
			$text = $eol . implode('', array_map(static fn(string $import): string => $eol . $namespace[1][0] . 'use ' . ltrim($import, '\\') . ';', $missing));

			return substr($source, 0, $at) . $text . substr($source, $at);
		}

		/* ── Expressions ─── */

		/**
		 * Expression PHP autonome d'une valeur de liste fermée (`Assert\Choice`) : constante de classe en FQCN absolu
		 * (\App\System\Core::STATUS_ACTIVATE), littéral tel quel ; null pour toute autre forme.
		 *
		 * Paramètre $selfClass : FQCN substitué à self:: / static::.
		 */
		public function portableExpression(string $source, Node\Expr $expr, string $selfClass): string|null {
			if ($expr instanceof Node\Expr\ClassConstFetch && $expr->class instanceof Node\Name && $expr->name instanceof Node\Identifier) {
				$class = $expr->class->toString();
				$class = in_array(strtolower($class), ['self', 'static'], true) ? $selfClass : $class;

				return '\\' . ltrim($class, '\\') . '::' . $expr->name->toString();
			}

			if ($expr instanceof Node\Scalar\String_ || $expr instanceof Node\Scalar\Int_ || $expr instanceof Node\Scalar\Float_) {
				return $this->text($source, $expr);
			}

			return null;
		}
	}
