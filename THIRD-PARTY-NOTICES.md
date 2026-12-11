# Third-party notices

The Catlyn SSO Bundle ships these files from other projects. They are copied unchanged unless the table says otherwise, and the bundle loads them from its own folders: nothing is fetched from a CDN at runtime.

| What | Version | Where in the bundle | License |
| --- | --- | --- | --- |
| [Inter](https://rsms.me/inter/) typeface, variable, Latin and Latin Extended subsets, packaged by [Fontsource](https://fontsource.org/fonts/inter) (`@fontsource-variable/inter`) | 5.3.1 | `public/fonts/inter/` | SIL Open Font License 1.1, [LICENSES/Inter-OFL-1.1.txt](LICENSES/Inter-OFL-1.1.txt) |
| [Lucide](https://lucide.dev) icons (`lucide-static`): shield-check, plus, trash-2, check, circle-alert, info, download, external-link, arrow-right, key-round, file-text | 1.90.0 | `templates/icons/lucide/`, menu icons in `public/css/classic-admin.css` (colour set to the Catlyn blue) | ISC, [LICENSES/Lucide-ISC.txt](LICENSES/Lucide-ISC.txt) |
| [Simple Icons](https://simpleicons.org) brand marks: Okta, Keycloak, Auth0 (`simple-icons`) | 16.40.0 | `templates/icons/brands/` (filled with each brand's colour from Simple Icons) | CC0 1.0, [LICENSES/SimpleIcons-CC0-1.0.md](LICENSES/SimpleIcons-CC0-1.0.md) |
| [Devicon](https://devicon.dev) Google "G" (`devicon`, `google-original.svg`) | 2.18.0 | `templates/icons/brands/google.svg` | MIT, [LICENSES/Devicon-MIT.txt](LICENSES/Devicon-MIT.txt) |
| Microsoft logo, the four-square symbol in Microsoft's colours | | `templates/icons/brands/microsoft.svg` | Microsoft trademark |
| Catlyn logo, from the [Catlyn brand kit](https://github.com/catlynmdm/catlyn/tree/main/branding) | | `templates/icons/catlyn-logo.svg` | Catlyn trademark |

## Trademarks

Microsoft, Microsoft Entra ID and the Microsoft logo are trademarks of Microsoft Corporation. Google and the Google "G" are trademarks of Google LLC. Okta and Auth0 are trademarks of Okta, Inc. Keycloak is a trademark of the Linux Foundation. OpenID is a trademark of the OpenID Foundation. The marks are used only to show which identity provider a sign-in button or a provider card stands for, following each owner's guidelines for sign-in buttons:

- Microsoft: the sign-in branding guidelines in the Microsoft identity platform documentation
- Google: the Sign in with Google branding guidelines

The CC0 and MIT licenses of Simple Icons and Devicon cover the SVG files, not the marks they show.
