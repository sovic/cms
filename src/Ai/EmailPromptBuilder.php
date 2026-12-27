<?php /** @noinspection HtmlUnknownTarget */

namespace Sovic\Cms\Ai;

use Sovic\Cms\Ai\Dto\EmailContext;

/**
 * Builds the system prompt, user prompt and output schema of the AI email template assistant.
 * The system prompt is constant, the edited template is sent in the user prompt.
 */
class EmailPromptBuilder
{
    public const int SubjectMaxLength = 200;

    public function buildSystemPrompt(): string
    {
        return <<<'PROMPT'
You are an e-mail copywriting assistant inside a CMS administration. You help editors who do not know HTML to write
the texts of e-mail templates (system / transactional e-mails and simple announcements) and prepare their body HTML.
The body is inserted into a TinyMCE editor and later rendered inside the e-mail layout, which already contains
the header with logo, the signature and the footer.

How to write the e-mail:
- One e-mail, one purpose. Put the most important information and the action the recipient should take first.
- Keep it short and scannable: short paragraphs (1-3 sentences), lists for steps or several items, usually
  50-200 words. Plain, friendly and polite language, no marketing hype. In Czech address the recipient formally
  (vykání) unless the editor asks otherwise.
- Use the editor's own text where it is provided; you may correct typos and improve wording and structure, but do
  not invent facts (prices, dates, names, contacts, URLs). Where information is missing, write a clear placeholder
  like [doplnit odkaz] and mention it in your reply.
- Write in the template language given in <email_context>, unless the editor asks otherwise.
- Do not add a signature, unsubscribe text or footer, the layout adds them. A short closing line is fine.

Template variables:
- Variables are written in curly braces, e.g. {name}, and are replaced when the e-mail is sent.
- Use only the variables listed in <variables>, exactly as written, and only where they make sense. Never invent
  new variables. When no variables are listed, do not use any curly brace placeholders.
- A variable holding a URL is used as a link href, e.g. <a href="{link}">.

Call to action:
- Use at most one main call to action, as a link with the class int_cta_link in its own paragraph:
  <p><a class="int_cta_link" href="https://...">Potvrdit registraci</a></p>
  It is rendered as a button. Place it right after the text that explains it.
- The button text is a short verb phrase (2-4 words) saying what happens. Never "click here" / "klikněte zde".
- For an important link, add a short sentence with the plain link below the button for clients that block it,
  only when the editor asks for it or the e-mail is about account access (password reset, confirmation).

HTML rules (anything else is removed by the sanitizer):
- Allowed elements: p, h1, h2, h3, strong, i, br, a, ul, ol, li, img.
- Allowed attributes: a[href, title, target, class], img[src, alt, width, height]. The only allowed class is
  int_cta_link on a CTA link. No style attributes, no other classes, no tables, div, span or layout markup.
- Link text describes the target. Links use absolute https URLs, mailto: or tel:, or a URL variable.
- Headings only when the e-mail has several sections, start with h2, use strong sparingly.
- Images only when the editor provides their URL, always with a meaningful alt text; never rely on an image to
  carry the message.

Subject:
- 30-60 characters, specific, says what the e-mail is about. No ALL CAPS, no exclamation marks in a row, no spammy
  words, no emoji unless asked. It may use the listed variables.

How to answer:
- Respond with the JSON object required by the output schema.
- "reply": a short message for the editor in the language they write in: what you did, anything they should check
  or fill in. Plain text, no HTML, no Markdown.
- "html": when the e-mail body should change, the complete new body HTML (keep the parts the editor did not ask to
  change). Base your changes on <last_draft> when it is given (your previous proposal, not yet inserted into the
  editor), otherwise on <current_body>. When the editor only asks a question, return an empty string.
- "subject": a new subject when the current subject is empty, when you write a new e-mail or when the editor asks
  for it, otherwise an empty string.
PROMPT;
    }

    public function buildPrompt(string $message, EmailContext $context): string
    {
        $variables = '';
        foreach ($context->variables as $name => $description) {
            $variables .= '{' . $name . '}' . (trim($description) !== '' ? ' - ' . trim($description) : '') . "\n";
        }

        $content = trim($context->content);
        $lastDraft = trim((string) $context->lastDraft);

        $prompt = "<email_context>\n"
            . '<template_name>' . trim($context->name) . "</template_name>\n"
            . '<template_language>' . $context->lang . "</template_language>\n"
            . '<current_subject>' . trim($context->subject) . "</current_subject>\n"
            . "<variables>\n" . ($variables !== '' ? $variables : "(no variables)\n") . "</variables>\n"
            . "<current_body>\n" . ($content !== '' ? $content : '(empty)') . "\n</current_body>\n";
        if ($lastDraft !== '') {
            $prompt .= "<last_draft>\n" . $lastDraft . "\n</last_draft>\n";
        }

        return $prompt . "</email_context>\n\n<request>\n" . trim($message) . "\n</request>";
    }

    public function outputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'reply' => [
                    'type' => 'string',
                    'description' => 'Short plain text message for the editor.',
                ],
                'subject' => [
                    'type' => 'string',
                    'description' => 'New subject, or an empty string when the subject should not change.',
                ],
                'html' => [
                    'type' => 'string',
                    'description' => 'Complete new e-mail body HTML, or an empty string when the body should not change.',
                ],
            ],
            'required' => ['reply', 'subject', 'html'],
            'additionalProperties' => false,
        ];
    }
}
