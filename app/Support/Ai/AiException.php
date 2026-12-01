<?php

namespace App\Support\Ai;

use RuntimeException;

/** AI is not configured, not in the plan, over the token limit, or the provider failed. */
class AiException extends RuntimeException {}
