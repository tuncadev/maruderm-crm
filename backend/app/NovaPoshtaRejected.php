<?php

namespace App;

use RuntimeException;

/** Nova Poshta refused the API key (missing, expired or invalid). */
class NovaPoshtaRejected extends RuntimeException {}
