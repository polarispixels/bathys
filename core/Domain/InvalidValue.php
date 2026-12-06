<?php

declare(strict_types=1);

namespace Bathys\Domain;

/**
 * The parent of every "this value breaks a rule" error in the domain.
 *
 * It exists so that adapters (the API, the UI) can catch one type and turn it
 * into a validation message, while each rule keeps its own named subclass.
 */
abstract class InvalidValue extends \InvalidArgumentException
{
    /**
     * Quotes rejected input for a message, but only when that is safe: valid
     * UTF-8, no control characters, and short. Otherwise a message could not be
     * encoded as JSON, could hide text in a log, or could copy a megabyte.
     */
    protected static function quote(string $given): string
    {
        if (preg_match('/\p{Cc}/u', $given) === 0 && mb_strlen($given, 'UTF-8') <= 100) {
            return "\"{$given}\"";
        }

        return 'That value';
    }
}
