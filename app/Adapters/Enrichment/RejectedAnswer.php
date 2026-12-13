<?php

declare(strict_types=1);

namespace App\Adapters\Enrichment;

use RuntimeException;

/** Why a model answer was refused. The message names a rule and a field, never the field's content. */
final class RejectedAnswer extends RuntimeException {}
