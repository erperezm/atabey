<?php

namespace App\Projects;

use LogicException;

/**
 * A project-scoped record was created or moved without a current project, or into another one.
 * It is a programming error, never caused by user input, so it surfaces as a 500.
 */
class MissingProjectException extends LogicException {}
