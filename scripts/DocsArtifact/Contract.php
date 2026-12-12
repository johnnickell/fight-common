<?php

declare(strict_types=1);

namespace Fight\Common\Tooling\DocsArtifact;

/**
 * Class Contract
 */
final class Contract
{
    public const array REQUIRED_FILES = [
        'index.html',
        '404.html',
        'search/search_index.json',
        'sitemap.xml'
    ];
    public const array CANONICAL_ROUTES = [
        'quick-start/',
        'architecture/',
        'components/values/',
        'components/collections/',
        'components/specifications/',
        'components/repositories/',
        'components/event-sourcing/',
        'components/utilities/',
        'components/messaging/',
        'components/validation/',
        'components/serialization/',
        'components/dependency-injection/',
        'components/http-client/',
        'components/auth/',
        'components/cache/',
        'components/files/',
        'components/file-transfer/',
        'components/templating/',
        'components/routing/',
        'components/mail/',
        'components/sms/',
        'components/sockets/',
        'components/observability/',
        'components/process/',
        'components/scheduler/',
        'frameworks/framework-support/',
        'frameworks/codeigniter/',
        'maintenance/contributing/',
        'maintenance/coding-standard/'
    ];
    public const array HOMEPAGE_TEXT = [
        'Build PHP apps with Fight Common',
        'composer require johnnickell/fight-common',
        'Browse components'
    ];
    public const array HOMEPAGE_OWNERSHIP_RAILS = [
        ['components/values/', 'Values', 'Domain · Adapter'],
        ['components/collections/', 'Collections', 'Domain'],
        ['components/specifications/', 'Specifications', 'Domain'],
        ['components/repositories/', 'Repositories', 'Domain · Application · Adapter'],
        ['components/event-sourcing/', 'Event Sourcing', 'Domain · Application · Adapter'],
        ['components/utilities/', 'Utilities', 'Domain'],
        ['components/messaging/', 'Messaging (CQRS)', 'Domain · Application · Adapter'],
        ['components/validation/', 'Validation', 'Application · Adapter'],
        ['components/serialization/', 'Serialization', 'Domain · Application'],
        ['components/dependency-injection/', 'Dependency Injection', 'Application'],
        ['components/http-client/', 'HTTP Client', 'Application · Adapter'],
        ['components/auth/', 'Auth', 'Domain · Application · Adapter'],
        ['components/cache/', 'Cache', 'Application · Adapter'],
        ['components/files/', 'Files', 'Application · Adapter'],
        ['components/file-transfer/', 'File Transfer', 'Application · Adapter'],
        ['components/templating/', 'Templating', 'Application · Adapter'],
        ['components/routing/', 'Routing', 'Application · Adapter'],
        ['components/mail/', 'Mail', 'Application · Adapter'],
        ['components/sms/', 'SMS', 'Application · Adapter'],
        ['components/sockets/', 'Sockets', 'Application · Adapter'],
        ['components/observability/', 'Observability', 'Domain · Application · Adapter'],
        ['components/process/', 'Process', 'Application · Adapter'],
        ['components/scheduler/', 'Scheduler', 'Application · Adapter'],
        ['frameworks/framework-support/', 'Framework Support', 'Adapter'],
        ['frameworks/codeigniter/', 'CodeIgniter', 'Adapter']
    ];
    public const array MAIL_ARTICLE_TEXT = [
        'Connect Systems',
        'Application · Adapter',
        'Send email through an application-owned port, then choose the transport at the boundary.',
        'PHP 8.5+',
        'symfony/mailer',
        'johnnickell/fight-common',
        'Consequential behavior',
        'Recipient overrides replace every original To, Cc, and Bcc recipient.',
        'Next steps'
    ];
    public const array MAIL_ARTICLE_CLASSES = [
        'atlas-component-rail',
        'atlas-breadcrumbs',
        'atlas-article-metadata',
        'atlas-local-contents',
        'atlas-relationship-diagram',
        'atlas-consequential-callout',
        'atlas-next-steps'
    ];
    public const array MAIL_ARTICLE_ANCHORS = [
        'configuration-formats',
        'symfony-configuration',
        'usage-examples'
    ];
    public const array MAIL_ARTICLE_HEADINGS = [
        [1, 'mail', 'Mail'],
        [2, 'configuration-formats', 'Configuration formats'],
        [2, 'mailmessage', 'MailMessage'],
        [2, 'mailservice-facade', 'MailService (Facade)'],
        [2, 'mailtransport', 'MailTransport'],
        [2, 'mailfactory', 'MailFactory'],
        [2, 'attachment', 'Attachment'],
        [2, 'priority', 'Priority'],
        [2, 'symfony-configuration', 'Symfony Configuration'],
        [2, 'usage-examples', 'Usage Examples']
    ];
    public const array MAIL_CONFIGURATION_FORMATS = [
        ['yaml', 'YAML', 'config/services.yaml'],
        ['xml', 'XML', 'config/services.xml'],
        ['php', 'PHP', 'config/services.php']
    ];
    public const string QUICK_START_INSTALLATION_COMMAND = 'composer require johnnickell/fight-common';
    public const string QUICK_START_EXPECTED_OUTPUT = <<<TEXT
        Order ORDER-1001 processed for CUSTOMER-42; fulfillment requested.
        TEXT;
    public const array QUICK_START_ARTICLE_ANCHORS = [
        'framework-neutral-quick-start',
        'install-fight-common',
        'pick-your-framework',
        'the-supporting-domain-type',
        'the-command',
        'the-event',
        'the-command-handler',
        'the-follow-up-command',
        'the-event-subscriber',
        'the-fulfillment-handler',
        'wire-the-application',
        'dispatch-the-command'
    ];
    public const array QUICK_START_EXECUTABLE_ANCHORS = [
        'quick-start-order-id',
        'quick-start-process-order-command',
        'quick-start-order-processed-event',
        'quick-start-process-order-handler',
        'quick-start-fulfill-order-command',
        'quick-start-order-processed-subscriber',
        'quick-start-fulfill-order-handler',
        'quick-start-composition',
        'quick-start-dispatch'
    ];
    public const array QUICK_START_FRAMEWORK_REPOSITORIES = [
        'https://github.com/johnnickell/project-symfony',
        'https://github.com/johnnickell/project-laravel',
        'https://github.com/johnnickell/project-yii',
        'https://github.com/johnnickell/project-codeigniter',
        'https://github.com/johnnickell/project-slim'
    ];
    public const string QUICK_START_COPY_FEATURE = 'content.code.copy';
    public const array QUICK_START_NEXT_PATHS = [
        '../architecture/',
        '../components/messaging/',
        '../components/repositories/',
        '../frameworks/framework-support/'
    ];
    public const array REQUIRED_LOCAL_ASSETS = [
        'assets/fonts/open-sans-v44-latin.woff2',
        'assets/fonts/source-sans-3-v19-latin.woff2',
        'assets/fonts/fira-code-v27-latin.woff2',
        'assets/fonts/manifest.json',
        'assets/identity/fight-mark-light.svg',
        'assets/identity/fight-mark-dark.svg',
        'assets/identity/fight-common-social-1280x640.png',
        'javascripts/atlas-format-tabs.js',
        'javascripts/atlas-article-accessibility.js'
    ];
    public const string GENERIC_SITE_DESCRIPTION = <<<TEXT
        A shared PHP library for Hexagonal Architecture, CQRS, and reusable domain primitives.
        TEXT;
    public const string COPY_CONTROL_SELECTOR = '.atlas-format-tabs__copy';
    public const array COPY_CONTROL_DECLARATIONS = [
        'flex'           => '0 0 44px',
        'inline-size'    => '44px',
        'min-block-size' => '44px'
    ];
    public const array NATIVE_CONTROL_SELECTORS = [
        '.md-header__button',
        '.md-code__button',
        '.md-clipboard',
        '.md-search__form > .md-search__icon',
        '.md-search__options > .md-search__icon'
    ];
    public const array NATIVE_CONTROL_DECLARATIONS = [
        'flex'            => '0 0 44px',
        'inline-size'     => '44px',
        'min-block-size'  => '44px',
        'min-inline-size' => '44px'
    ];
    public const array FOOTER_DEFAULT_TOKEN_SELECTORS = [
        ':root',
        '[data-md-color-scheme="default"]'
    ];
    public const array FOOTER_SLATE_TOKEN_SELECTORS = [
        '[data-md-color-scheme="slate"]'
    ];
    public const array FOOTER_TOKEN_NAMES = [
        '--fight-footer-surface',
        '--fight-footer-text',
        '--fight-footer-link',
        '--fight-footer-focus'
    ];
    public const string MATERIAL_FOOTER_LINK_SELECTOR = 'html .md-footer-meta.md-typeset a';
    public const string FOOTER_LINK_SELECTOR = 'html .atlas-footer .md-footer-meta.md-typeset .atlas-footer__links a';
    public const array FOCUSED_FOOTER_LINK_SELECTORS = [
        'html .atlas-footer .md-footer-meta.md-typeset .atlas-footer__links a:focus-visible',
        'html .atlas-footer .md-footer-meta.md-typeset .atlas-footer__links a.focus-visible'
    ];
    public const array FOOTER_RULES = [
        [
            ['.atlas-footer'],
            [
                'background-color' => 'var(--fight-footer-surface)',
                'color'            => 'var(--fight-footer-text)'
            ]
        ],
        [
            [
                '.atlas-footer a:focus-visible',
                '.atlas-footer button:focus-visible',
                '.atlas-footer input:focus-visible',
                '.atlas-footer select:focus-visible',
                '.atlas-footer summary:focus-visible',
                '.atlas-footer textarea:focus-visible',
                '.atlas-footer [tabindex]:focus-visible'
            ],
            [
                'outline-color' => 'var(--fight-footer-focus)'
            ]
        ]
    ];
    public const array FONT_ENTRY_KEYS = [
        'family',
        'version',
        'weight',
        'subset',
        'file',
        'sha256',
        'source',
        'license'
    ];
    public const array FONT_LICENSE_KEYS = [
        'spdx',
        'file',
        'sha256',
        'source',
        'copyright',
        'reserved_font_names'
    ];
    public const array EXPECTED_FONT_DISTRIBUTIONS = [
        [
            'family'  => 'Open Sans',
            'version' => '44',
            'weight'  => '600',
            'subset'  => 'latin',
            'file'    => 'open-sans-v44-latin.woff2',
            'sha256'  => '6d030a368703b1104f229bdb0f73bf653134a95d9d68e06a7c1a52549f594cc3',
            'source'  => self::OPEN_SANS.'memSYaGs126MiZpBA-UvWbX2vVnXBbObj2OVZyOOSr4dVJWUgsgH1x4gaVIUwaEQbjA.woff2',
            'license' => [
                'spdx'                => 'OFL-1.1',
                'file'                => 'licenses/open-sans-v44-ofl-1.1.txt',
                'sha256'              => 'fbbbcfef55318de350562559b671360de6d597112ecc5c73881b05092db89602',
                'source'              => 'https://raw.githubusercontent.com/google/fonts/main/ofl/opensans/OFL.txt',
                'copyright'           => self::OPEN_SANS_COPYRIGHT,
                'reserved_font_names' => []
            ]
        ],
        [
            'family'  => 'Source Sans 3',
            'version' => '19',
            'weight'  => '400 600',
            'subset'  => 'latin',
            'file'    => 'source-sans-3-v19-latin.woff2',
            'sha256'  => 'ac057a5593cbe3df0d2585da5dd5f33b8efa84aa30550c710fe061b37fc5c54b',
            'source'  => 'https://fonts.gstatic.com/s/sourcesans3/v19/nwpStKy2OAdR1K-IwhWudF-R3w8aZejf5Hc.woff2',
            'license' => [
                'spdx'                => 'OFL-1.1',
                'file'                => 'licenses/source-sans-3-v19-ofl-1.1.txt',
                'sha256'              => '09746787287a289323b0ec3cff4d1a4a801331b82b7207c1e186f5d26619a392',
                'source'              => 'https://raw.githubusercontent.com/google/fonts/main/ofl/sourcesans3/OFL.txt',
                'copyright'           => self::SOURCE_COPYRIGHT.self::SOURCE_TRADEMARK,
                'reserved_font_names' => ['Source']
            ]
        ],
        [
            'family'  => 'Fira Code',
            'version' => '27',
            'weight'  => '400 500',
            'subset'  => 'latin',
            'file'    => 'fira-code-v27-latin.woff2',
            'sha256'  => 'd32d5b5a7c9720cf3812f7d1e3ebdb54116f8f656e7471a03a5a93bdd93c98b3',
            'source'  => 'https://fonts.gstatic.com/s/firacode/v27/uU9NCBsR6Z2vfE9aq3bh3dSDqFGedA.woff2',
            'license' => [
                'spdx'                => 'OFL-1.1',
                'file'                => 'licenses/fira-code-v27-ofl-1.1.txt',
                'sha256'              => '926041dac670e6922505e35ac1661a4e8d20f1ffeabbbcb5edb5544370702369',
                'source'              => 'https://raw.githubusercontent.com/google/fonts/main/ofl/firacode/OFL.txt',
                'copyright'           => self::FIRA_COPYRIGHT,
                'reserved_font_names' => []
            ]
        ]
    ];

    private const string OPEN_SANS = 'https://fonts.gstatic.com/s/opensans/v44/';
    private const string OPEN_SANS_COPYRIGHT = <<<TEXT
        Copyright 2020 The Open Sans Project Authors (https://github.com/googlefonts/opensans)
        TEXT;
    private const string SOURCE_COPYRIGHT = <<<TEXT
        Copyright 2010-2020 Adobe (http://www.adobe.com/), with Reserved Font Name 'Source'. All Rights Reserved.
        TEXT;
    private const string SOURCE_TRADEMARK = <<<TEXT
         Source is a trademark of Adobe in the United States and/or other countries.
        TEXT;
    private const string FIRA_COPYRIGHT = <<<TEXT
        Copyright 2014-2020 The Fira Code Project Authors (https://github.com/tonsky/FiraCode)
        TEXT;
}
