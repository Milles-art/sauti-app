<?php

namespace App\Services;

use RuntimeException;

/**
 * A user-facing reason a link could not be read. The message is safe to show
 * directly; raw tool output never leaves the server.
 */
class MediaFetchException extends RuntimeException
{
}
