<?php

namespace App\Service\Formulas;

class Token
{
    public const string NUMBER = 'NUMBER';
    public const string STRING = 'STRING';
    public const string BOOLEAN = 'BOOLEAN';
    public const string IDENTIFIER = 'IDENTIFIER';
    public const string FIELD_REF = 'FIELD_REF';
    public const string OPERATOR = 'OPERATOR';
    public const string COMPARISON = 'COMPARISON';
    public const string LPAREN = 'LPAREN';
    public const string RPAREN = 'RPAREN';
    public const string COMMA = 'COMMA';
    public const string EOF = 'EOF';

    public string $type;
    public mixed $value;
    public int $position;

    public function __construct(string $type, mixed $value, int $position)
    {
        $this->type = $type;
        $this->value = $value;
        $this->position = $position;
    }
}
