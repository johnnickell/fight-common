<?php

declare(strict_types=1);

namespace Fight\Test\Common\Fixture\Validation;

use Fight\Common\Application\Attribute\Validation;

/**
 * Class LoginAction
 */
final class LoginAction
{
    /**
     * Handles the fixture request
     */
    #[Validation(formName: 'login', rules: [
        ['field' => 'email', 'label' => 'Email', 'rules' => 'required|type[string]|min_length[1]|max_length[254]'],
        ['field' => 'email', 'label' => 'Email', 'rules' => 'email', 'serverOnly' => true],
        ['field' => 'password', 'label' => 'Password', 'rules' => 'required|type[string]'],
        ['field' => 'remember', 'label' => 'Remember', 'rules' => 'required|type[bool]', 'serverOnly' => true]
    ])]
    public function handle(): void
    {
    }
}
