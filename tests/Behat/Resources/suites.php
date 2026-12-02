<?php

declare(strict_types=1);

use Behat\Config\Config;
use Behat\Config\Profile;

// Put your Behat suites definitions here

return (new Config())
    ->withProfile(
        (new Profile('default')),
    )
;
