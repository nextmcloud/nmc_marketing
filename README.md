# MagentaCLOUD Marketing Integration

`nmc_marketing` integrates the Telekom consent management and marketing
services into the MagentaCLOUD web interface.

The application manages the consent-controlled browser login, integrates
the external Tealium consent management script and extends the Nextcloud
Content Security Policy (CSP) with explicitly configured trusted origins.

## Features

- Integration of Telekom / Tealium consent management.
- Consent-controlled redirect to the Telekom OIDC login provider.
- Support for accepted, declined and individual cookie preferences.
- Automatic login redirect when a valid consent decision already exists.
- Configurable trusted CSP origins.
- Configurable exclusion of native mobile clients.
- Preservation of direct administrator login and client login flows.
- Error handling for unavailable or delayed consent management services.
- Automated JavaScript and PHP unit tests.

## Requirements

| Component | Version |
| --- | --- |
| Nextcloud | 33–35 |
| PHP | 8.3 or later |
| Node.js | 22.13+ or 24.x |
| npm | 10.x or 11.x |
| Composer | 2.9 or later |
| user_oidc | Compatible MagentaCLOUD version |

Node.js, npm and Composer development dependencies are required for
development and package creation, but not for running the prebuilt
application.

## Installation

Install the application in the Nextcloud custom app directory.

Enable the application from the Nextcloud administration interface
or execute the following command from the Nextcloud server directory:

```bash
php occ app:enable nmc_marketing
```

Verify that the application is enabled:

```bash
php occ app:list
```

When upgrading an existing installation, ensure that the application
version supports the installed Nextcloud major version.

## Configuration

### OIDC integration

The application requires a configured Telekom OIDC provider in
`user_oidc`.

The provider display name must contain `Telekom` so that the application
can identify the corresponding alternative login provider.

The following app configuration is required:

```bash
php occ config:app:set user_oidc allow_multiple_user_backends --value=1
```

Verify the configuration:

```bash
php occ config:app:get user_oidc allow_multiple_user_backends
```

This allows Nextcloud to render its regular login page before the
OIDC redirect takes place.

The marketing application then evaluates the consent status and
initiates the redirect to Telekom.

Setting `allow_multiple_user_backends` to `0` may cause user_oidc
to redirect directly to the identity provider, bypassing the
consent-controlled browser login.

The direct Nextcloud administrator login remains available at:

```text
/login?direct=1
```

The availability of this route does not replace server-side
authentication and access control policies.

### Marketing configuration

Configure the marketing integration in the Nextcloud
`config/config.php` file.

Example:

```php
'nmc_marketing' => [
    'url' => 'https://tags.example.com/utag.js',

    'trusted_script_urls' => [
        'https://tags.example.com',
    ],

    'trusted_font_urls' => [
        'https://ebs10.telekom.de',
    ],

    'trusted_image_urls' => [
        'https://pix.telekom.de',
    ],

    'allow_legacy_inline_scripts' => true,
],
```

The URLs shown above are examples. Replace them with the approved
Telekom marketing service URLs for the respective environment.

The configured `url` must use HTTPS.

### Configuration options

| Option | Description |
| --- | --- |
| `url` | HTTPS URL of the external Tealium marketing script. |
| `trusted_script_urls` | Trusted origins for external JavaScript resources. |
| `trusted_font_urls` | Trusted origins for external font resources. |
| `trusted_image_urls` | Trusted origins for external image resources. |
| `allow_legacy_inline_scripts` | Controls the legacy inline-script CSP exception. Defaults to `true`. |

Configured CSP URLs are normalized to their origins.
Paths and query parameters are removed.

Invalid CSP sources are ignored and logged.

Only explicitly required and approved origins should be configured.

### Legacy inline scripts

For compatibility with the existing Telekom marketing integration,
the application supports the legacy inline-script CSP exception
on the following routes:

```text
/
/login
/login/flow/grant
```

The exception can be disabled:

```php
'nmc_marketing' => [
    // Other marketing configuration...
    'allow_legacy_inline_scripts' => false,
],
```

Disabling this exception is recommended once the Telekom marketing
integration has been verified to work without it.

The effective CSP also depends on the policies provided by Nextcloud
and other enabled applications.

### Mobile client exclusion

The consent layer can be excluded for native mobile clients by
configuring identifiable User-Agent substrings:

```php
'nmc_marketing.mobile_user_agents' => [
    'Nextcloud-android',
    'MagentaCLOUD-android',
    'Magenta-android',
    'Nextcloud-iOS',
    'MagentaCLOUD-iOS',
    'Nextcloud iOS',
    'MagentaCLOUD iOS',
    'Magenta-iOS',
    '(Android)',
    '(iOS)',
],
```

This configuration uses case-sensitive substring matching, not
regular expressions.

If no custom list is configured, the application uses its built-in
default list.

The configured User-Agent values identify native clients for consent
layer handling. They are not intended as an authentication or
security mechanism.

## Consent-controlled login

The application distinguishes between the following Tealium
consent states:

| Consent state | Tealium value | Behaviour |
| --- | --- | --- |
| No decision | `0` | Wait for the consent decision. |
| Accepted | `1` | Redirect to Telekom login. |
| Declined | `-1` | Redirect to Telekom login. |
| Individual preferences | Array of valid consent categories | Redirect to Telekom login. |
| Unavailable or invalid | Missing or unsupported value | Do not automatically redirect. |

Declining optional cookies must not prevent users from logging in.

The application checks the consent state during initialization and
when consent-related events are received.

Supported events include:

- `consentChanged`
- `consent_loaded`
- `consent_updated`

The application also supports delayed initialization of the
consent management service and previously stored consent decisions.

If the service remains unavailable during the consent check,
an error message is displayed instead of automatically redirecting.

### Login flow

```mermaid
flowchart TD
    A[Nextcloud browser login] --> B{Direct login requested?}
    B -->|Yes| C[Regular Nextcloud login]
    B -->|No| D{Telekom provider available?}
    D -->|No| C
    D -->|Yes| E{Valid consent decision?}
    E -->|Yes| G[Telekom OIDC login]
    E -->|No decision| F[Consent management layer]
    F -->|Decision saved| G
    E -->|Service unavailable| H[Display error after timeout]
```

Automatic OIDC redirection is not applied to direct administrator
login, client login flows or two-factor authentication pages.

## Development

### Project structure

```text
nmc_marketing/
├── .github/
│   └── workflows/
├── appinfo/
│   └── info.xml
├── js/
│   └── consent.js
├── lib/
│   ├── AppInfo/
│   │   └── Application.php
│   └── Listener/
│       ├── BeforeTemplateRenderedListener.php
│       └── CSPListener.php
├── src/
│   ├── consent.js
│   └── consentUtils.mjs
├── tests/
│   ├── js/
│   │   └── consentUtils.test.mjs
│   ├── bootstrap.php
│   └── CSPListenerTest.php
├── composer.json
├── composer.lock
├── eslint.config.mjs
├── Makefile
├── package.json
├── package-lock.json
└── phpunit.xml
```

### Install development dependencies

Run the following commands from the application directory:

```bash
composer install
npm ci
```

Alternatively:

```bash
make install
```

### Build JavaScript

```bash
npm run build
```

The frontend is bundled and minified using esbuild.

The generated JavaScript is written to:

```text
js/consent.js
```

The application does not require Vue, Webpack or a separate
frontend framework.

For continuous rebuilding during development:

```bash
npm run watch
```

Changes to the JavaScript source must be accompanied by an updated
compiled bundle.

### JavaScript tests

```bash
npm run test
```

Run tests in watch mode:

```bash
npm run test:watch
```

Generate a coverage report:

```bash
npm run test:coverage
```

The coverage report is written to:

```text
coverage/lcov.info
```

### PHP tests

```bash
composer test:unit
```

The PHP unit tests use the Nextcloud server classes from the local
server installation.

By default, the bootstrap expects the application to be located
inside a Nextcloud app directory, for example:

```text
nextcloud/customapps/nmc_marketing/
```

For a different directory layout, specify the Nextcloud server root:

```bash
NEXTCLOUD_ROOT=/path/to/nextcloud composer test:unit
```

The existing unit tests do not require a separate running database
or a complete web server installation.

### Code quality

Check JavaScript:

```bash
npm run lint
```

Fix JavaScript formatting issues where supported:

```bash
npm run lint:fix
```

Check PHP syntax and coding standards:

```bash
composer lint
composer cs:check
```

Automatically fix PHP coding standard violations:

```bash
composer cs:fix
```

PHP 8.3 is recommended for PHP Coding Standard checks because
it is the minimum supported PHP version.

### Security checks

```bash
npm audit
composer audit
```

The Composer and npm lock files are committed to the repository
to ensure reproducible dependency installation.

### Run all checks

```bash
make check
```

## Continuous integration

GitHub Actions provide automated checks for:

- JavaScript linting.
- JavaScript unit tests.
- JavaScript coverage reports.
- JavaScript build verification.
- PHP syntax validation.
- PHP coding standards.
- PHP unit tests.
- Composer and npm security audits.

The JavaScript workflows cover Node.js 22 and 24.

The PHP unit test matrix targets Nextcloud 33, 34 and 35 with
PHP 8.3 and 8.4.

## Release management

Application packages are created using the MagentaCLOUD release
workflow:

```text
.github/workflows/nmc-app-release.yml
```

The workflow delegates package creation to the shared
MagentaCLOUD application build workflow:

```text
nextmcloud/.github/.github/workflows/nmc-app-build.yml
```

The release process installs production dependencies, builds the
JavaScript assets, removes development files and creates the
application release archive.

The compiled `js/consent.js` must be included in the release package.

## Troubleshooting

### The regular Nextcloud login page remains visible

Verify that:

- `nmc_marketing` is enabled.
- The application supports the installed Nextcloud version.
- `user_oidc` is enabled.
- `allow_multiple_user_backends` is set to `1`.
- The Telekom OIDC provider is configured.
- The provider display name contains `Telekom`.
- The compiled `js/consent.js` exists.
- The marketing script and consent state are available.

### The consent layer is not displayed

Check:

- The configured marketing script URL.
- The browser network requests.
- Browser console errors.
- Content Security Policy violations.
- The configured mobile User-Agent exclusions.
- Whether a consent decision already exists.

### Redirect to Telekom does not occur

Check:

- Whether the Tealium consent manager is initialized.
- The returned consent state.
- Whether a consent event is emitted after the user makes a decision.
- Whether the Telekom alternative login provider URL is available.
- Whether the current request is a regular browser login.

The automatic redirect is intentionally disabled for
`/login?direct=1`.

## License

AGPL-3.0-or-later.

Copyright T-Systems International and contributors.

See `COPYING`, `COPYING.txt` and `COPYING.DTAG` for licensing
information.
