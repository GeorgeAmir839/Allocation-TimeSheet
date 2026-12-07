<?php

namespace App\Services;

use RuntimeException;

/**
 * A file-level problem that refuses the whole upload (missing columns, no data rows).
 */
class TimesheetImportException extends RuntimeException {}
