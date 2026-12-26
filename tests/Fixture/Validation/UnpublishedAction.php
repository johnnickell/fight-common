<?php

declare(strict_types=1);

namespace Fight\Test\Common\Fixture\Validation;

use Fight\Common\Application\Attribute\Validation;

/**
 * Class UnpublishedAction
 */
final class UnpublishedAction
{
    /**
     * Handles the fixture request
     */
    #[Validation(rules: [['field' => 'page', 'label' => 'Page', 'rules' => 'type[int]']])]
    public function handle(): void
    {
    }
}
