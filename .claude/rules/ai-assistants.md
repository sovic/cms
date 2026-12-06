# AI assistants in admin sections

Conventions for AI assistants (Anthropic Claude) in admin sections of `sovic/cms`. Follow these when creating a new
assistant or changing an existing one. Existing assistants:

| Assistant | Kind                  | Service                | API controller                  | UI                                       |
|-----------|-----------------------|------------------------|---------------------------------|------------------------------------------|
| Page      | chat, stored history  | `AiPageAssistant`      | `Api/Web/AiController`          | drawer `ai-assistant-drawer`             |
| Metadata  | one-shot, fills form  | `AiMetadataAssistant`  | `Api/Web/AiController`          | button `ai-metadata-button`              |
| Email     | chat, stateless       | `AiEmailAssistant`     | `Api/Web/AiEmailController`     | drawer `ai-email-assistant-drawer`       |

User-facing docs are in `docs/ai-*.md`, one file per assistant, linked from `docs/README.md`.

## Pick the kind

- **One-shot** (fill a few fields): service on top of `AiJsonCompletion`, a button next to the fields, fills only
  empty fields.
- **Stateless chat** (default for a new content assistant): service on top of `AiJsonCompletion`. The client sends
  the unsaved form values and its last draft with every request, the chat lives in the drawer only. No entities, no
  migration, works for new (unsaved) records.
- **Stored chat**: only when the history must survive a reload or generations are long (whole pages). Needs
  `AiConversation` / `AiMessage`, `AiRequestLock` and the history polling recovery of `ai-assistant.js`. Ask before
  adding a new one, it needs a migration in host apps.

## Backend

### Service (`src/Ai/`)

- `Ai{Section}Assistant`, `readonly class`, autowired (the whole `src/Ai/` is loaded as services, except `Dto/` and
  `Exception/`).
- Prompt building in a separate `{Section}PromptBuilder` (no dependencies) with `buildSystemPrompt()`,
  `buildPrompt()` / `buildMessages()` and `outputSchema()`, so it can be unit tested.
- Input and output as DTOs in `src/Ai/Dto/` (`{Section}Context`, `{Section}Draft` / `AiResponse`).
- The API key and model are always the current user's (`UserAiSetting`); never a shared key. Missing key →
  `MissingApiKeyException`.
- Effort / max tokens are constants of the assistant: `low` for short texts, `medium` for whole pages
  (`%ai_effort%`).

### Prompt

- System prompt is a constant string (byte-stable, so it can be prompt cached). Variable data goes into the user
  turn, in XML tags: `<{section}_context>` with the current unsaved values, then `<request>`.
- Always contains: who the editor is (no HTML knowledge), where the output is inserted and what the layout already
  adds, the allowed HTML of the section (matching its sanitizer), write in the record language unless asked,
  **do not invent facts** (prices, dates, names, contacts, URLs) and leave `[doplnit …]` placeholders instead,
  and the description of each output field.
- Structured output via JSON schema (`outputConfig.format`), `additionalProperties: false`, all fields required.
  Always a `reply` field (short plain text for the editor, in their language, no HTML / Markdown); content fields
  are an empty string when nothing should change.
- Content fields return the complete new content, not a diff.

### Output handling

- Never trust model HTML: sanitize it server side with the section's sanitizer (`HtmlSanitizer` for pages,
  `EmailHtmlSanitizer` for emails) before returning it, and again when the form is saved.
- Trim and cut text fields to the column length; single-line fields collapse whitespace.
- Validate the decoded answer shape and throw `AiResponseException::InvalidResponse` when it does not match.

### API controller (`src/Controller/Admin/Api/Web/`)

- Extends `AbstractBaseApiController`, `use AiApiTrait`.
- Route `/admin/api/web/ai/{section}/…`, name `admin:api:web:ai:{section}:{action}`, `POST` for generations. Keep
  every assistant under `/admin/api/web/ai/` — the nginx timeout location covers that prefix.
- Order of checks: `denyAccessUnlessGranted('ROLE_ADMIN')` → user instance → `failIfAiDisabled()` → load the record
  (`aiFail('{section}_not_found', 404)`) → input validation (`empty_message`, `message_too_long` with max length
  constants) → generation.
- Read server-side data (language, variables, permissions) from the database, not from the request. Unsaved form
  values come from the request.
- Catch `AiException` and return `aiFailFromException()`. Errors are JSend fails with a translated message from
  the `ai` domain (`translations/ai+intl-icu.cs.yaml`, `api.{error}`); add new error keys there.
- `set_time_limit(180)` for generations. Response fields `snake_case`.
- Rate limiting: calls are paid by the user's own API key, so no limiter is needed. A stored chat uses
  `AiRequestLock` against duplicate generations.

### Admin controller

- `use AiControllerTrait` and `$this->assign('ai_enabled', $this->isAiEnabled($em))` (sorted with the other
  assigns). Templates check `ai_enabled|default(false)`.

## UI

### Entry point

- `ai_enabled`: button `btn-light-success` with `bi bi-stars` and the label *AI asistent*, id
  `ai-{section}-assistant-toggle` (drawer toggle).
- Not enabled: only an icon button (`btn btn-icon btn-light`, muted `bi bi-stars`, no label) linking to
  `admin:ai:settings` in a new tab (keeps unsaved edits), with `aria-label` and the tooltip *AI asistent není
  aktivní, zapněte jej a zadejte API klíč v nastavení*. In a sidebar of full-width buttons (page / post edit), put
  it in a `d-flex gap-2` row next to the public link button (`flex-grow-1`), never on a row of its own.

### Drawer (`templates/admin/partials/ai-{section}-assistant-drawer.html.twig`)

- Same structure as the existing drawers: Keen drawer from the end, `640px` on `md+`, `z-index: 1150`; header with
  title and *Začít znovu* / *Nová konverzace* + close; scrollable message list with an empty state (what the
  assistant does + 3 example requests); footer with textarea (`maxlength` = server limit, Ctrl+Enter sends), a note
  that inserting does not save the record, and the send button with `data-kt-indicator` progress.
- Ids prefixed per section (`kt-drawer-ai-{section}`, `ai-{section}-messages`, …), so two assistants never clash.
- Configuration through `data-*` attributes on the drawer (API URL, editor id, input selectors, settings URL),
  include the drawer outside the `<form>`.
- Doc comment at the top of the partial listing its variables.
- Messages: badge *Vy* (`badge-light-primary`) / *Asistent* (`badge-light-success`), text with `textContent`
  (never `innerHTML` for model text).
- Answer with content: preview in an `<iframe sandbox="allow-same-origin">` (never `allow-scripts`) built with
  `srcdoc`, auto-sized; actions *Nahradit …* (confirm when the editor is not empty, inside
  `undoManager.transact`), *Vložit na pozici kurzoru*, *Kopírovat HTML*, plus section-specific ones (*Použít
  předmět*). After inserting: `editor.setDirty(true)`, `editor.save()`, toast reminding to save.
- Never save the record from the assistant.

### JavaScript (`src/Resources/public/js/ai-{section}-assistant.js`)

- Plain JS IIFE, `'use strict'`, prototype class initialized on `DOMContentLoaded` when the drawer exists. Uses the
  admin globals `axios`, `toastr`, `tinymce`, `bootstrap`.
- Included in the template's `javascripts` block only when `ai_enabled`.
- `REQUEST_TIMEOUT` longer than the server chain (250 s, see the timeout table in `docs/ai-page-assistant.md`).
- Error toast: `payload.data.message`, with an *Otevřít nastavení* link when `payload.data.settings_url` is set
  (copy `showError()` from an existing assistant).
- While busy, disable input, send and reset buttons. A failed request removes the optimistic user message and keeps
  the text in the input.
- All UI texts in Czech.

## Tests

- Unit test the prompt builder (`tests/Ai/{Section}PromptBuilderTest.php`): context in the prompt, empty values,
  schema fields, stable system prompt.
- Sanitizer behavior for new allowed markup goes to the sanitizer test.
- Tests run in the `sovic-web-dev` container (`docker exec -w /var/www/cms sovic-web-dev vendor/bin/phpunit`),
  host PHP lacks extensions.

## Checklist

1. Right kind (one-shot / stateless chat / stored chat)?
2. System prompt constant, context in XML tags, "do not invent facts", allowed HTML matches the sanitizer?
3. Model HTML sanitized server side, text fields cut to column length?
4. Endpoint under `/admin/api/web/ai/`, `ROLE_ADMIN`, `failIfAiDisabled()`, `AiApiTrait` errors translated?
5. Toggle / disabled link, drawer ids prefixed, preview sandboxed without scripts, nothing auto-saved?
6. Docs file + `docs/README.md` link, prompt builder test?
