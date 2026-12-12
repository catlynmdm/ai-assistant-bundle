# Third-party notices

The bundle ships these files unchanged in `public/vendor/`. They are served by Catlyn itself, no CDN is
contacted at runtime.

| Asset | Version | Source | License | Files |
|---|---|---|---|---|
| Inter (variable), by Rasmus Andersson | Inter 4, via `@fontsource-variable/inter` 5.3.1 | https://github.com/rsms/inter | SIL Open Font License 1.1 | `public/vendor/inter/` (license in `OFL.txt`) |
| Lucide icons | `lucide-static` 1.90.0 | https://github.com/lucide-icons/lucide | ISC | `public/vendor/lucide/` (license in `LICENSE`) |

`public/img/ai-assistant.svg` is the Lucide `sparkles` icon. Same ISC license.

## Composer dependencies

Installed by Composer, not shipped in this repository.

| Package | License |
|---|---|
| `anthropic-ai/sdk` | Apache-2.0 |
| `guzzlehttp/guzzle` | MIT |
| `doctrine/dbal` | MIT |
| Symfony components | MIT |
| `dompdf/dompdf` (optional) | LGPL-2.1 |
| `phpoffice/phpspreadsheet` (optional) | MIT |

Claude is a trademark of Anthropic. The name only labels the provider an admin picks and does not imply
endorsement.
