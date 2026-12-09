<?php

namespace App\Support\Google;

use RuntimeException;

/** A Google call that failed; the message is safe to show to the admin (French). */
class GoogleException extends RuntimeException {}
