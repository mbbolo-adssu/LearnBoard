<?php

namespace App\Services\Ai;

use RuntimeException;

/** Thrown with a message that is safe to show to the user. */
class AiUnavailable extends RuntimeException {}
