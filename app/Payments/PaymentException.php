<?php

namespace App\Payments;

use RuntimeException;

/** A payment or a connection that failed; the message is shown (French, no secrets). */
class PaymentException extends RuntimeException {}
