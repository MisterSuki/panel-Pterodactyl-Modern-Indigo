<?php

declare(strict_types=1);

namespace ModernIndigo\Assistant\Services;

use RuntimeException;

/** A mistake of an AI in a call of a tool: told back to the AI (in English), so it fixes its call. */
final class ToolError extends RuntimeException {}
