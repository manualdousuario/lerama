<?php

namespace App\Doctrine;

use Doctrine\ORM\Query\AST\Functions\FunctionNode;
use Doctrine\ORM\Query\AST\Node;
use Doctrine\ORM\Query\Parser;
use Doctrine\ORM\Query\SqlWalker;
use Doctrine\ORM\Query\TokenType;

/**
 * Busca no índice FULLTEXT: MATCH_AGAINST(i.title, i.content, :termo).
 */
final class MatchAgainst extends FunctionNode
{
    /** @var list<Node> */
    private array $columns = [];

    private Node|string $needle;

    public function parse(Parser $parser): void
    {
        $parser->match(TokenType::T_IDENTIFIER);
        $parser->match(TokenType::T_OPEN_PARENTHESIS);

        $this->columns[] = $parser->StateFieldPathExpression();
        $parser->match(TokenType::T_COMMA);
        $this->columns[] = $parser->StateFieldPathExpression();
        $parser->match(TokenType::T_COMMA);
        $this->needle = $parser->StringPrimary();

        $parser->match(TokenType::T_CLOSE_PARENTHESIS);
    }

    public function getSql(SqlWalker $sqlWalker): string
    {
        return \sprintf(
            'MATCH(%s) AGAINST (%s IN BOOLEAN MODE)',
            implode(', ', array_map(static fn (Node $column): string => $column->dispatch($sqlWalker), $this->columns)),
            $this->needle instanceof Node ? $this->needle->dispatch($sqlWalker) : $this->needle,
        );
    }
}
