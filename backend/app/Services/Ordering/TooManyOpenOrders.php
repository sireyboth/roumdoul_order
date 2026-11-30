<?php

namespace App\Services\Ordering;

/**
 * Thrown inside OrderPlacer's transaction when a table already has too many
 * unserved orders. Caught outside it, so the security log row is not rolled back.
 */
class TooManyOpenOrders extends \RuntimeException {}
