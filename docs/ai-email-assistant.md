# AI email template assistant

The email template edit form (`admin:email:edit`) can show an AI assistant (Anthropic Claude) that writes the
subject and body of the template from the editor's instructions, following basic e-mail guidelines:

- one purpose per e-mail, the main information and action first, short paragraphs, 50–200 words,
- at most one call to action, as a `<a class="int_cta_link">` link in its own paragraph (rendered as a button by
  `EmailTheme`),
- only the template variables of the e-mail (`EmailSettingsInterface::getVariablesForEmailId()`), never invented
  ones; missing facts are left as `[doplnit …]` placeholders,
- only the elements kept by `EmailHtmlSanitizer`, no signature or footer (the layout adds them),
- a 30–60 character subject without spammy wording.

The guidelines live in `EmailPromptBuilder::buildSystemPrompt()`.

## Availability

The same as the page assistant: the user needs an API key and the assistant enabled in their AI settings
(`/admin/ai/settings`), see [ai-page-assistant.md](ai-page-assistant.md). It works for new, not yet saved
templates too.

## Routes

Host apps that load the whole `vendor/sovic/cms/src/Controller` directory get the endpoint automatically. Apps that
import sovic/cms controllers one by one must add `Admin/Api/Web/AiEmailController.php` next to the email
controllers, otherwise the email edit form fails with *Unable to generate a URL for the named route
"admin:api:web:ai:email:message"*:

```yaml
cms_admin_api_web_ai_email:
    resource: '../../vendor/sovic/cms/src/Controller/Admin/Api/Web/AiEmailController.php'
    type: attribute
```

## How it works

- `POST /admin/api/web/ai/email/{id}/message` (`id` 0 for a new template) with the request, the unsaved name,
  subject and body, and the last draft of the assistant.
- The assistant is stateless, no conversation is stored and no migration is needed. The chat lives in the drawer
  until the page is reloaded; follow-up requests work with the last draft until it is inserted into the editor,
  then with the editor content.
- The answer HTML is sanitized by `EmailHtmlSanitizer`. The preview shows it formatted by the email theme
  (`EmailManager::formatHtml()`), without the layout.
- Nothing is saved automatically: *Nahradit text*, *Vložit na pozici kurzoru* and *Použít předmět* only change the
  form.

Uses `AiJsonCompletion` with `low` effort and the user's model. The request timeout chain is the same as for the
page assistant (`/admin/api/web/ai/` location in nginx).
