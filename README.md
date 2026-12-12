<p align="center">
  <picture>
    <source srcset="./docs/assets/catlyn-logo-tagline-dark-bg.svg" media="(prefers-color-scheme: dark)" />
    <img src="./docs/assets/catlyn-logo-tagline-light-bg.svg" alt="Catlyn" width="360" />
  </picture>
</p>

<h3 align="center">Single sign-on for Catlyn: Microsoft Entra ID and OpenID Connect</h3>

<p align="center">
  <a href="LICENSE"><img src="https://img.shields.io/badge/license-GPLv3-2ea44f" alt="GPLv3" /></a>
  <img src="https://img.shields.io/badge/Catlyn-1.x-00B8E6" alt="Catlyn 1.x" />
  <img src="https://img.shields.io/badge/PHP-8.5%20%7C%208.4-777BB4?logo=php&logoColor=white" alt="PHP 8.5 and 8.4" />
  <img src="https://img.shields.io/badge/Symfony-7.4%20LTS-000000?logo=symfony" alt="Symfony 7.4 LTS" />
  <img src="https://img.shields.io/badge/OpenID%20Connect-supported-F78C40?logo=openid&logoColor=white" alt="OpenID Connect" />
  <img src="https://img.shields.io/badge/Microsoft%20Entra%20ID-supported-0078D4" alt="Microsoft Entra ID" />
</p>

<p align="center">
  <a href="#install"><b>Install</b></a> ·
  <a href="#set-up-microsoft-entra-id"><b>Entra ID guide</b></a> ·
  <a href="#configuration"><b>Configuration</b></a> ·
  <a href="https://github.com/catlynmdm/catlyn"><b>Catlyn</b></a> ·
  <a href="https://catlyn.io"><b>Website</b></a>
</p>

<p align="center">
  <img src="docs/screenshots/providers.webp" alt="Single sign-on settings in Catlyn: Microsoft and Google Workspace live, Okta in setup" width="900" />
</p>

People sign in to Catlyn with the work account they already have: Microsoft Entra ID (Azure AD), Google Workspace, Okta, Keycloak, Auth0 or any OpenID Connect provider. Admins set it up in a four step wizard in the Catlyn UI, roles follow the identity provider's app roles or groups, and every sign-in lands in a searchable login log. Username and password login keeps working as a fallback. Free and open source under GPLv3, like Catlyn itself.

## Why this bundle

| | | |
| --- | --- | --- |
| ✅ | **Set up from the UI** | A four step wizard: provider, connect, users and roles, test and go live. No YAML needed |
| ✅ | **Microsoft Entra ID and OpenID Connect** | Authorization code flow with PKCE, state and nonce, ID token signature checks against the provider's keys |
| ✅ | **Users and roles** | Users created on first sign-in, linked by a stable ID, roles mapped from app roles or groups |
| ✅ | **Login logs** | Every sign-in and sign-out, SSO and password, with filters, CSV export and automatic clean-up |
| ✅ | **Secrets stay secret** | Client secrets encrypted with libsodium or read from an environment variable, never logged |
| ✅ | **Both admin screens** | Buttons on the `/admin` login page, entries in the admin menu, and pages you can embed anywhere |
| ✅ | **Looks like Catlyn** | Catlyn's colours and the Inter typeface, bundled with the plugin; no CDN calls |

## What's in it

<table>
  <tr>
    <td width="50%" valign="top">
      <b>Identity providers</b><br />
      Presets for Microsoft Entra ID, Google Workspace, Okta, Keycloak and Auth0, plus any OpenID Connect provider through its discovery URL. Several providers can be live at once, in the order you choose.
    </td>
    <td width="50%" valign="top">
      <b>Setup wizard</b><br />
      Copy-ready redirect URIs, provider-specific steps, a discovery check, and a test sign-in that shows the claims and the roles a person would get, without changing any user.
    </td>
  </tr>
  <tr>
    <td width="50%" valign="top">
      <b>Users and roles</b><br />
      Create users on first sign-in or only allow existing ones, link by email, keep name and email in sync, limit to email domains or tenants, map roles in replace or add mode, and a default role.
    </td>
    <td width="50%" valign="top">
      <b>Login logs</b><br />
      Time, user, provider, method, result, reason, IP address and device for every sign-in and sign-out. Filter, page, export to CSV, and keep entries for 7 to 3650 days.
    </td>
  </tr>
</table>

## Screenshots

<table>
  <tr>
    <td width="50%"><img src="docs/screenshots/wizard-provider.webp" alt="Step 1 of the setup wizard: choose the identity provider" /><br /><sub><b>Step 1, provider</b>: pick Entra ID, Google, Okta, Keycloak, Auth0 or any OpenID Connect provider</sub></td>
    <td width="50%"><img src="docs/screenshots/wizard-connect-entra.webp" alt="Step 2 of the setup wizard for Microsoft Entra ID" /><br /><sub><b>Step 2, connect</b>: the redirect URI to copy and the steps in the Microsoft Entra admin center</sub></td>
  </tr>
  <tr>
    <td width="50%"><img src="docs/screenshots/wizard-users-roles.webp" alt="Step 3 of the setup wizard: users and role mapping" /><br /><sub><b>Step 3, users and roles</b>: who can sign in and which Catlyn role they get</sub></td>
    <td width="50%"><img src="docs/screenshots/wizard-test-go-live.webp" alt="Step 4 of the setup wizard: test and go live" /><br /><sub><b>Step 4, test and go live</b>: a checklist, a test sign-in, then Go live</sub></td>
  </tr>
  <tr>
    <td width="50%"><img src="docs/screenshots/login-logs.webp" alt="Login logs with filters" /><br /><sub><b>Login logs</b>: every sign-in and sign-out, with filters and CSV export</sub></td>
    <td width="50%"><img src="docs/screenshots/admin-login.webp" alt="The Catlyn admin login page with Sign in with Microsoft and Google buttons" /><br /><sub><b>Admin login</b>: the provider buttons under the Catlyn login form</sub></td>
  </tr>
</table>

<details>
<summary>More screenshots</summary>

| | |
| --- | --- |
| <img src="docs/screenshots/wizard-connect-oidc.webp" alt="Connect step for a generic OpenID Connect provider" /><br /><sub>Connect step for any OpenID Connect provider</sub> | <img src="docs/screenshots/test-result.webp" alt="Result of a test sign-in" /><br /><sub>Test sign-in result with claims and roles</sub> |
| <img src="docs/screenshots/preferences.webp" alt="Preferences" /><br /><sub>Preferences: login page buttons, password logging, retention</sub> | <img src="docs/screenshots/admin-menu.webp" alt="Admin menu entries" /><br /><sub>Settings › Users &amp; roles › Single sign-on in <code>/admin</code></sub> |
| <img src="docs/screenshots/sign-in-error.webp" alt="Sign-in error page" /><br /><sub>A clear error with a reference for the admin</sub> | <img src="docs/screenshots/providers-empty.webp" alt="No providers yet" /><br /><sub>The first visit, before any provider is added</sub> |

</details>

## Requirements

| | Version |
| --- | --- |
| Catlyn | 1.0 or later |
| PHP | 8.4, 8.5, with `sodium`, `openssl` and `json` |
| Symfony | 7.4 |
| Database | MariaDB 11.4 or later, MySQL 8.4 or later |
| HTTPS | Required in production: identity providers refuse plain HTTP redirect URIs, except `localhost` |

## Install

```bash
composer require catlyn/sso-bundle
```

Enable it in `config/bundles.php`:

```php
Catlyn\SsoBundle\CatlynSsoBundle::class => ['all' => true],
```

Then install it:

```bash
bin/console catlyn:bundle:install CatlynSsoBundle
bin/console assets:install public
```

With the Catlyn Docker setup, run the commands with `docker compose exec php`.

The installer adds the bundle's tables and two permissions. Routes and services load from the bundle's `config/catlyn/routing.yaml` and `config/services.yaml`.

Then:

1. **Create an encryption key** for client secrets and put it in `.env.local` or your secret store:

   ```bash
   bin/console catlyn:sso:generate-key
   # CATLYN_SSO_ENCRYPTION_KEY=base64...
   ```

   Without it the bundle derives a key from `kernel.secret`. That works, but rotating `APP_SECRET` would then make stored client secrets unreadable, so set a dedicated key in production.

2. **Give the permissions** to the right roles in **Settings › Users & roles**. Administrators have both.

   | Permission | Allows |
   | --- | --- |
   | `catlyn_sso_settings` | Managing identity providers and preferences |
   | `catlyn_sso_logs` | Viewing and exporting login logs |

3. **Add your first identity provider** in **Settings › Users & roles › Single sign-on** in `/admin`, or at `/catlyn/settings/sso`.

## Set up Microsoft Entra ID

The wizard shows these steps with the redirect URI ready to copy.

1. In the Microsoft Entra admin center, go to **Identity › Applications › App registrations › New registration**.
2. Under **Redirect URI** choose **Web** and paste `https://<your-host>/auth/sso/<provider>/callback`.
3. From **Overview**, copy the **Application (client) ID** and **Directory (tenant) ID**.
4. In **Certificates & secrets › Client secrets**, create a secret and copy its **Value**.
5. Optional but recommended: create **App roles** (for example `Catlyn.Editor`, `Catlyn.Admin`), assign them under **Enterprise applications › Users and groups**, and map them to Catlyn roles in step 3. App roles arrive in the `roles` claim.

To use security groups instead, add a **groups claim** under **Token configuration**, set the groups claim name to `groups` in step 3, and map group object IDs. For people in more than 200 groups, turn on **Look up groups for people in many groups** and grant `GroupMember.Read.All` with admin consent.

Multi-tenant setups (`organizations` or `common`) must list the allowed tenant IDs. The bundle refuses to save a multi-tenant provider without that list, so a random Microsoft account cannot sign in.

## Set up other OpenID Connect providers

Create a confidential (web) client with the authorization code flow, add the redirect URI, and paste the issuer URL into the wizard. Select **Check** to read the discovery document.

| Provider | Issuer URL | Groups claim |
| --- | --- | --- |
| Google Workspace | `https://accounts.google.com` | none (use allowed domains and a default role) |
| Okta | `https://<org>.okta.com` or `https://<org>.okta.com/oauth2/default` | `groups` (add a groups claim to the app) |
| Keycloak | `https://<host>/realms/<realm>` | `groups`, or `realm_access.roles` |
| Auth0 | `https://<tenant>.auth0.com/` | a namespaced claim added by an Action |

Claim names accept dot paths for nested values, such as `realm_access.roles`.

## How sign-in works

1. The login button sends people to `/auth/sso/<provider>/login`. A random state, nonce and PKCE verifier are stored in the session for 10 minutes and can be used once.
2. The provider redirects to `/auth/sso/<provider>/callback`. The code is exchanged for tokens, and the ID token's signature, issuer, audience, expiry and nonce are checked.
3. The user is found by a stored link (provider + subject). On first sign-in it can be linked to an existing user with the same verified email, or created.
4. Roles are mapped. In "Replace" mode the user's roles always match what the provider sends; in "Only add" mode roles are added but never removed. If nothing matches and there is no default role, sign-in is refused.
5. The user is signed in to the admin firewall (and the workspace firewall, when the workspace is installed) and sent to the page they started from (local paths only) or the configured landing page.

Catlyn's own two-factor prompt is skipped for SSO sign-ins, so enforce MFA at the identity provider. If a user has "Two-factor authentication required" turned on in Catlyn, Catlyn may still ask them to set it up; turn that off for SSO-only users. Inactive Catlyn users stay blocked even if the provider lets them in.

## Catlyn workspace

If `catlyn/workspace-bundle` is installed, nothing else is needed: the workspace login page shows a button for each live provider, and a sign-in opens both the workspace and the classic `/admin`.

## Use it in your own pages

**Login buttons** on any Twig page:

```twig
{{ catlyn_sso_buttons({ return: '/app', theme: 'light' }) }}
```

Include `bundles/catlynsso/css/sso.css` on that page. For a JavaScript frontend, `GET /auth/sso/providers` returns the enabled providers with their labels and login URLs.

**Settings inside another layout:** point the bundle at your own layout.

```yaml
# config/packages/catlyn_sso.yaml
catlyn_sso:
    layout: '@App/catlyn/settings_shell.html.twig'
```

The layout must load `bundles/catlynsso/css/sso.css` and `bundles/catlynsso/js/sso.js`, and render `{% block catlyn_sso_content %}{% endblock %}` inside an element with the class `cs`. Or load any page in an iframe with `?embed=1` for a compact view without the header.

**Theme:** colours, radius and font are CSS variables (`--cs-primary`, `--cs-radius`, `--cs-font` and so on) at the top of `sso.css`. They default to the Catlyn workspace colours.

## Configuration

All keys are optional.

```yaml
catlyn_sso:
    default_target_path: /admin          # landing page after SSO when no return path was given
    password_login_path: /admin/login    # fallback link shown on errors
    public_base_url: ~                   # e.g. https://pim.example.com when behind a proxy
    encryption_key: '%env(default::CATLYN_SSO_ENCRYPTION_KEY)%'
    firewalls: [catlyn_admin]            # firewalls SSO signs in to and whose logins are logged
    layout: '@CatlynSso/layout/base.html.twig'
    settings_permission: catlyn_sso_settings
    logs_permission: catlyn_sso_logs
    classic_login_buttons: true
    http_timeout: 10                     # seconds for calls to the identity provider
```

In the UI, under **Preferences**: show buttons on the `/admin` login page, log password sign-ins too, and how long to keep log entries (7 to 3650 days, default 90).

<details>
<summary>Console commands</summary>

| Command | Use |
| --- | --- |
| `catlyn:sso:generate-key` | Print a new encryption key |
| `catlyn:sso:providers` | List providers |
| `catlyn:sso:providers <slug> --disable` | Turn a provider off when the UI is not reachable |
| `catlyn:sso:purge-logs [--days=N]` | Delete old log entries now |

Old log entries are also deleted by the maintenance job (`bin/console catlyn:maintenance`, normally run by cron).

</details>

<details>
<summary>Database tables</summary>

| Table | Content |
| --- | --- |
| `catlyn_sso_provider` | Providers, settings (JSON), encrypted secret |
| `catlyn_sso_identity` | Links between provider subjects and Catlyn users |
| `catlyn_sso_login_log` | Login and logout log |
| `catlyn_sso_setting` | Preferences |

`bin/console catlyn:bundle:uninstall CatlynSsoBundle` drops these tables and the two permissions. Users stay.

</details>

## Security

- Client secrets are encrypted with libsodium (XSalsa20-Poly1305) before they are stored, or read from an environment variable you name in the wizard. They are never shown again after saving.
- ID tokens must be signed with RS, PS or ES algorithms. `none` and HMAC tokens are rejected.
- Discovery, token and key URLs must use HTTPS (except `localhost`). Microsoft Graph paging is limited to `graph.microsoft.com`.
- Return paths are limited to local paths to prevent open redirects.
- Every settings form uses CSRF tokens. Deleting a provider requires typing its name.
- Log details are scrubbed of anything that looks like a token, code, secret or password. CSV exports are protected against spreadsheet formula injection.
- Users created on first sign-in get a random password hash, so they can only sign in through SSO until an administrator sets a password.

Found a vulnerability? Please don't open a public issue; write to [hello@catlyn.io](mailto:hello@catlyn.io).

## Tests

```bash
composer install
vendor/bin/phpunit
```

The unit tests cover role mapping, claim reading, ID token validation (signature, issuer, audience, nonce, expiry, key rotation, algorithm allow-list), secret encryption, open-redirect protection, state handling, PKCE and the wizard's validation.

The full sign-in against a live identity provider, the database repositories and the hand-off to the admin firewall are not covered by automated tests. Try them on a staging Catlyn with a test tenant before going live; the wizard's **Test sign-in** shows exactly what would happen without changing any user.

## Resources

| | |
| --- | --- |
| [Catlyn](https://github.com/catlynmdm/catlyn) | The open-source PIM, MDM, DAM and CMS this bundle is for |
| [Documentation](https://docs.catlyn.io) | Install, use, configure and extend Catlyn |
| [Changelog](CHANGELOG.md) | What changed in each version |
| [Third-party notices](THIRD-PARTY-NOTICES.md) | Fonts, icons and logos shipped with the bundle, and their licenses |

## License

The Catlyn SSO Bundle is licensed under the GNU General Public License v3.0 or later, see [LICENSE](LICENSE). The Inter typeface, Lucide icons and provider marks it ships keep their own licenses, listed in [THIRD-PARTY-NOTICES.md](THIRD-PARTY-NOTICES.md).

Catlyn is maintained by [Vezo Labs](https://vezolabs.com/).

© 2026 Catlyn Contributors
