<?php

namespace App\Services\Discovery;

use RuntimeException;

/** A store answered, but not with its catalog. The code is the HTTP status. */
class CatalogHttpException extends RuntimeException {}
