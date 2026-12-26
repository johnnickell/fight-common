<?php

declare(strict_types=1);

namespace Fight\Test\Common\Fixture\Validation;

use Fight\Common\Application\Attribute\Validation;

/**
 * Class ConfirmationAction
 */
final class ConfirmationAction
{
    /**
     * Handles the fixture request
     */
    #[Validation(formName: 'confirmation', rules: [
        ['field' => 'password', 'label' => 'Password', 'rules' => 'required|type[string]|min_length[8]'],
        [
            'field'  => 'password_confirmation',
            'label'  => 'Confirmation',
            'rules'  => 'same[password]',
            'errors' => ['same' => 'Passwords must match.']
        ],
        ['field' => 'reset_token', 'label' => 'Token', 'rules' => 'required|type[string]', 'serverOnly' => true]
    ])]
    public function handle(): void
    {
    }
}
