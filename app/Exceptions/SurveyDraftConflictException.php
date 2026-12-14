<?php

namespace App\Exceptions;

use RuntimeException;

class SurveyDraftConflictException extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('Le brouillon a changé dans une autre fenêtre. Rechargez les dernières modifications avant de continuer.');
    }
}
