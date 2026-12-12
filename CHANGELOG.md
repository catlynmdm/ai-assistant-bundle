# Changelog

## 1.0.0 - 2026-12-11

- First release: a chat in Catlyn that searches, looks up, creates, updates and deletes data objects, finds assets, runs workflow steps and exports reports.
- Every change is a preview with old and new values, saved only after the user confirms it.
- Permissions screen: modules, actions, classes, hidden fields, report formats, bulk and daily limits, rules per role.
- The signed-in user's own Catlyn rights always apply on top of the AI policy.
- CSV, Excel (with `phpoffice/phpspreadsheet`) and PDF (with `dompdf/dompdf`) reports.
- Anthropic Claude through the official `anthropic-ai/sdk`, or any OpenAI-compatible endpoint.
- Encrypted API key or `env:` reference, connection test, activity log and `catlyn:ai-assistant:check` command.
- Entries in the classic admin Tools menu and, with `catlyn/workspace-bundle`, the workspace sidebar.
- Self-hosted Inter font and Lucide icons, see THIRD-PARTY-NOTICES.md.
