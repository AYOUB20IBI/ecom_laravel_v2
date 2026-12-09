<?php

namespace App\Support\Feeds;

use RuntimeException;

/** A scheduled import that cannot run; the message is shown to the team (French, no secrets). */
class FeedException extends RuntimeException {}
