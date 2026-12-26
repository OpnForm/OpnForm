<?php

namespace App\Service\Formulas;

use Exception;

class FormulaException extends Exception
{
    public function __construct(string $message, protected ?int $position = null, protected string $errorType = 'error')
    {
        parent::__construct($message);
    }

    public function getPosition(): ?int
    {
        return $this->position;
    }

    public function getErrorType(): string
    {
        return $this->errorType;
    }

    public function toArray(): array
    {
        return [
            'message' => $this->getMessage(),
            'position' => $this->position,
            'type' => $this->errorType,
        ];
    }
}
