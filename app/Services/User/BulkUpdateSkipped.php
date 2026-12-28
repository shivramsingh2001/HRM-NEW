<?php

namespace App\Services\User;

use RuntimeException;

/** Why one employee could not be changed in a bulk edit; the message is shown to the user. */
class BulkUpdateSkipped extends RuntimeException
{
}
