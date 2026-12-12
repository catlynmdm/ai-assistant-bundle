<p align="center">
  <picture>
    <source srcset="./docs/img/catlyn-logo-dark-bg.svg" media="(prefers-color-scheme: dark)" />
    <img src="./docs/img/catlyn-logo-light-bg.svg" alt="Catlyn" width="300" />
  </picture>
</p>

<h1 align="center">AI Assistant Bundle</h1>

<h3 align="center">Find, create, update and export Catlyn data by asking in plain language, inside the limits an admin sets</h3>

<p align="center">
  <a href="https://github.com/catlynmdm/ai-assistant-bundle/actions/workflows/ci.yaml"><img src="https://github.com/catlynmdm/ai-assistant-bundle/actions/workflows/ci.yaml/badge.svg" alt="CI" /></a>
  <a href="https://packagist.org/packages/catlyn/ai-assistant-bundle"><img src="https://img.shields.io/packagist/v/catlyn/ai-assistant-bundle?label=packagist&color=2ea44f" alt="Packagist" /></a>
  <a href="LICENSE.md"><img src="https://img.shields.io/badge/license-GPLv3-2ea44f" alt="GPLv3" /></a>
  <a href="https://github.com/catlynmdm/catlyn"><img src="https://img.shields.io/badge/Catlyn-1.x%20LTS-1d4ed8" alt="Catlyn 1.x LTS" /></a>
  <img src="https://img.shields.io/badge/PHP-8.5%20%7C%208.4-777BB4?logo=php&logoColor=white" alt="PHP 8.5 and 8.4" />
  <img src="https://img.shields.io/badge/Symfony-7.4%20LTS-000000?logo=symfony" alt="Symfony 7.4 LTS" />
</p>

<p align="center">
  <a href="https://github.com/catlynmdm/catlyn"><b>Catlyn</b></a> ·
  <a href="https://docs.catlyn.io"><b>Documentation</b></a> ·
  <a href="https://catlyn.io"><b>Website</b></a> ·
  <a href="mailto:hello@catlyn.io"><b>hello@catlyn.io</b></a>
</p>

<p align="center">
  <img src="docs/screenshots/chat-search.webp" alt="AI Assistant chat: a GTIN lookup, a list of shoes without a description and a PDF report" width="900" />
</p>

Editors ask things like *"Find the product with GTIN 4006381333931"* or paste a supplier's text and say
*"Create a product from this"*. The assistant searches, maps the text to the fields of your class, checks it,
and shows the change as a preview. Nothing is saved until the user presses **Confirm**. An admin decides which
parts of Catlyn it may touch, which actions it may take and which fields it never sees.

## Why this bundle

| | | |
| --- | --- | --- |
| ✅ | **Plain language** | search, look up, count, create, update, delete, move through workflow and export reports from one chat |
| ✅ | **Nothing changes by itself** | every write is a preview with before and after values, applied only when the user confirms it |
| ✅ | **Admin in control** | turn modules and actions on or off, limit classes, hide fields, pick report formats, narrow per role |
| ✅ | **Catlyn rights still apply** | the assistant acts as the signed-in user and can never do more than that user can |
| ✅ | **Only this project** | it answers about this project's data and politely declines anything else |
| ✅ | **Audit trail** | every question, preview, confirmation, cancellation and blocked attempt is logged with the user and time |
| ✅ | **Your choice of model** | Anthropic Claude through the official PHP SDK, or any OpenAI-compatible endpoint, including self-hosted models |

## What's in it

<table>
  <tr>
    <td width="50%" valign="top">
      <img src="public/vendor/lucide/message-square.svg" width="20" alt="" /> <b>Chat</b><br />
      Results come back as tables, object cards and download buttons, with links that open the object in Catlyn. Suggestions help new users start.
    </td>
    <td width="50%" valign="top">
      <img src="public/vendor/lucide/shield-check.svg" width="20" alt="" /> <b>Confirm before save</b><br />
      Create, update, delete and workflow steps show a preview with each field's old and new value. Previews expire after 30 minutes.
    </td>
  </tr>
  <tr>
    <td width="50%" valign="top">
      <img src="public/vendor/lucide/sliders-horizontal.svg" width="20" alt="" /> <b>Permissions screen</b><br />
      Modules, actions, classes, hidden fields, report formats, a bulk limit, a daily question limit and rules per role.
    </td>
    <td width="50%" valign="top">
      <img src="public/vendor/lucide/file-spreadsheet.svg" width="20" alt="" /> <b>Reports</b><br />
      CSV, Excel and PDF exports of any search, with hidden fields left out. Links work for 24 hours and only for the user who asked.
    </td>
  </tr>
  <tr>
    <td width="50%" valign="top">
      <img src="public/vendor/lucide/history.svg" width="20" alt="" /> <b>Activity</b><br />
      Daily counts, token use, filters and the full detail of each entry, for admins.
    </td>
    <td width="50%" valign="top">
      <img src="public/vendor/lucide/settings.svg" width="20" alt="" /> <b>Setup</b><br />
      Provider, model, effort and an encrypted API key, with a connection test. An entry in the admin UI and in the workspace sidebar.
    </td>
  </tr>
</table>

## Screenshots

<table>
  <tr>
    <td width="50%"><img src="docs/screenshots/chat-create.webp" alt="Creating a product from pasted text, shown as a preview to confirm" /><br /><sub><b>Create from text</b>: pasted details mapped to fields, waiting for confirmation</sub></td>
    <td width="50%"><img src="docs/screenshots/chat-update.webp" alt="A confirmed price change on three products, and a delete the admin does not allow" /><br /><sub><b>Update</b>: before and after for each object, and a polite no when delete is off</sub></td>
  </tr>
  <tr>
    <td width="50%"><img src="docs/screenshots/permissions.webp" alt="Permissions: modules, actions, classes, hidden fields, reports and role rules" /><br /><sub><b>Permissions</b>: what the assistant may see and do</sub></td>
    <td width="50%"><img src="docs/screenshots/activity.webp" alt="Activity log with filters and one entry opened" /><br /><sub><b>Activity</b>: who asked what, and what changed</sub></td>
  </tr>
  <tr>
    <td width="50%"><img src="docs/screenshots/setup.webp" alt="Setup: provider, model, effort and API key" /><br /><sub><b>Setup</b>: model and key, with a connection test</sub></td>
    <td width="50%"><img src="docs/screenshots/chat-empty.webp" alt="Empty chat with suggested questions" /><br /><sub><b>Start</b>: suggestions and what the assistant may do for this user</sub></td>
  </tr>
</table>

## Requirements

| | Version |
| --- | --- |
| Catlyn | 1.0 or later |
| PHP | 8.5 or 8.4, with the `sodium` extension |
| Symfony | 7.4 |
| Database | MariaDB 11.4 or later, or MySQL 8.4 or later. The bundle adds three small tables. |
| Model | an Anthropic API key, or an OpenAI-compatible endpoint |
| Optional | `dompdf/dompdf` for PDF reports, `phpoffice/phpspreadsheet` for Excel reports |

## Install

**1. Add the bundle**, and the report packages you want:

```bash
composer require catlyn/ai-assistant-bundle

composer require dompdf/dompdf                # PDF reports
composer require phpoffice/phpspreadsheet     # Excel reports
```

**2. Enable it** in `config/bundles.php`, then install it (tables, permissions) and publish its assets:

```php
Catlyn\AiAssistantBundle\CatlynAiAssistantBundle::class => ['all' => true],
```

```bash
bin/console catlyn:bundle:install CatlynAiAssistantBundle
bin/console assets:install public
```

**3. Give it its own encryption key** for the saved API key. Without one, the key is derived from `APP_SECRET`,
and changing `APP_SECRET` later would make the saved API key unreadable.

```bash
php -r "echo base64_encode(random_bytes(32)), PHP_EOL;"
# put the output in .env.local or your secret store
CATLYN_AI_ASSISTANT_KEY=...
```

**4. Open it.** Clear the cache, then open **AI Assistant** in the Tools menu of the admin UI, or
`/admin/catlyn/ai-assistant`. On first open an admin lands on **Setup**: pick the provider and model, enter the
key (or `env:ANTHROPIC_API_KEY`), press **Test connection** and save.

**5. Give access.** Two permissions are added under the category "Catlyn":

| Permission | Lets a user |
| --- | --- |
| `catlyn_ai_assistant` | use the chat |
| `catlyn_ai_assistant_admin` | change permissions and setup, and read the activity log |

Admins have both. With the Catlyn Docker setup, run the commands with `docker compose exec php`.

## How a change is made

1. The user asks, for example *"Set the price of the Trail Runner range to 99"*.
2. The model finds the objects with read tools, then calls a write tool. The bundle checks the request against
   the AI policy and the user's own Catlyn rights, validates every value against the class definition and builds
   a preview. Nothing is written.
3. The user sees the preview with each object, field, old value and new value, and presses **Confirm** or **Cancel**.
4. On confirm, the bundle checks the policy, the user's rights and the preview's age again, then saves. A delete
   moves objects to the recycle bin. The result and the user are logged.

A preview belongs to the user who asked for it and can be confirmed once.

## Permission model

What the assistant may do for a user is the **AI policy** and the user's **own Catlyn rights**, whichever is
stricter.

| Setting | Effect |
| --- | --- |
| Modules | data objects, assets (read only), reports and exports, workflow |
| Actions | read, create, update, delete. Untick all but read for a read-only assistant. |
| Classes | all classes, or only the ones you pick |
| Hidden fields | never read, shown, exported or changed, in every class that has a field of that name |
| Report formats | CSV, Excel, PDF |
| Most objects in one change | caps bulk updates and deletes (default 25) |
| Questions per user per day | 0 means no limit |
| Rules per role | take modules or actions away from a role. A role rule can only narrow the policy, never widen it. |

Tools the policy does not allow are not even offered to the model.

## What is sent to the model

The user's question and the recent chat, the names and titles of the allowed classes and fields, and the
results of the tools the model calls in that turn, such as the rows it searched for. Hidden fields are removed
before anything leaves Catlyn. Assets are described by path, type and size; file contents are never sent.

If your project data must not leave your network, point the **OpenAI-compatible** provider at a model you
host yourself.

## Console command

```bash
bin/console catlyn:ai-assistant:check                       # tables, setup and key
bin/console catlyn:ai-assistant:check --ping                # also send a short test request to the model
bin/console catlyn:ai-assistant:check --cleanup             # expire old previews, remove old exports
bin/console catlyn:ai-assistant:check --cleanup --purge-log-days=180
```

Run `--cleanup` once a day from cron.

<details>
<summary>Tools the model can call</summary>

| Tool | Module and action | What it does |
| --- | --- | --- |
| `describe_data_model` | objects, read | lists the allowed classes and their fields |
| `search_objects` | objects, read | filters, sorting, paging, counts |
| `get_object` | objects, read | one object with its values |
| `search_assets` | assets, read | finds images and files by name, type or folder |
| `export_report` | reports | CSV, Excel or PDF of a search |
| `create_object` | objects, create | preview of a new object |
| `update_objects` | objects, update | preview of changed values, publish or unpublish |
| `delete_objects` | objects, delete | preview of a move to the recycle bin |
| `list_workflow_transitions` | workflow | the steps an object can take now |
| `workflow_transition` | workflow | preview of a workflow step |

</details>

<details>
<summary>Model settings</summary>

- **Anthropic Claude** uses the official `anthropic-ai/sdk` package. The default model is `claude-opus-5-5`
  with effort **medium**, which suits catalog work. Prompt caching is on, so repeated questions cost less.
- **Retry on a backup model** lets the Anthropic API answer with another Claude model when the first one
  declines a request.
- **OpenAI-compatible** works with any endpoint that speaks the Chat Completions format with tools, such as a
  self-hosted model behind vLLM or Ollama.
- **Most tool steps per question** (default 8) stops a question that would loop.

</details>
