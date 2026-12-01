<?php

namespace App\Services;

use RuntimeException;

/** The engine refused a request or could not be reached (code = HTTP status). */
class EngineException extends RuntimeException {}
