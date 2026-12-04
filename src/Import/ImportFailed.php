<?php

declare(strict_types=1);

namespace Digitalku\Modules\ImportExport\Import;

use RuntimeException;

/** The file cannot be imported; the message is shown to the user. */
class ImportFailed extends RuntimeException {}
