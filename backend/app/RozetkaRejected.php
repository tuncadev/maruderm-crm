<?php

namespace App;

use RuntimeException;

/** Rozetka refused the seller login (wrong username or password). */
class RozetkaRejected extends RuntimeException {}
