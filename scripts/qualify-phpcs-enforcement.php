<?php

declare(strict_types=1);

namespace Fight\Common\Tooling;

use Fight\Common\Tooling\Phpcs\EnforcementQualification;

require_once __DIR__.'/Phpcs/EnforcementQualification.php';

exit(new EnforcementQualification(dirname(__DIR__))->run());
