<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * An uploaded file has more rows than SpreadsheetReader::MAX_ROWS. Its own class, so the import
 * pages can show "split the file" instead of the generic "could not be read" (review 7,
 * security H2).
 */
class TooManyRows extends RuntimeException {}
