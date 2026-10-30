<?php

namespace App;

use RuntimeException;

/** A tool failure the model can read and recover from; never carries file contents or secrets. */
class AiWorkspaceException extends RuntimeException {}
