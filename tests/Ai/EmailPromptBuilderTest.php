<?php

namespace Sovic\Cms\Tests\Ai;

use PHPUnit\Framework\TestCase;
use Sovic\Cms\Ai\Dto\EmailContext;
use Sovic\Cms\Ai\EmailPromptBuilder;

final class EmailPromptBuilderTest extends TestCase
{
    public function testSystemPromptMentionsCtaClass(): void
    {
        $prompt = (new EmailPromptBuilder())->buildSystemPrompt();

        self::assertStringContainsString('<a class="int_cta_link"', $prompt);
        self::assertSame($prompt, (new EmailPromptBuilder())->buildSystemPrompt());
    }

    public function testPromptContainsContextAndVariables(): void
    {
        $prompt = (new EmailPromptBuilder())->buildPrompt(' Napiš potvrzení. ', new EmailContext(
            'Registrace',
            'Potvrzení registrace',
            'cs',
            '<p>Dobrý den</p>',
            ['name' => 'Jméno uživatele', 'link' => ''],
        ));

        self::assertStringContainsString('<template_name>Registrace</template_name>', $prompt);
        self::assertStringContainsString('<current_subject>Potvrzení registrace</current_subject>', $prompt);
        self::assertStringContainsString("{name} - Jméno uživatele\n{link}\n", $prompt);
        self::assertStringContainsString("<current_body>\n<p>Dobrý den</p>\n</current_body>", $prompt);
        self::assertStringNotContainsString('<last_draft>', $prompt);
        self::assertStringEndsWith("<request>\nNapiš potvrzení.\n</request>", $prompt);
    }

    public function testPromptEmptyValuesAndLastDraft(): void
    {
        $prompt = (new EmailPromptBuilder())->buildPrompt('Zkrať to.', new EmailContext('', '', 'en', ' ', [], '<p>Draft</p>'));

        self::assertStringContainsString("<variables>\n(no variables)\n</variables>", $prompt);
        self::assertStringContainsString("<current_body>\n(empty)\n</current_body>", $prompt);
        self::assertStringContainsString("<last_draft>\n<p>Draft</p>\n</last_draft>", $prompt);
        self::assertStringContainsString('<template_language>en</template_language>', $prompt);
    }

    public function testOutputSchemaRequiresAllFields(): void
    {
        $schema = (new EmailPromptBuilder())->outputSchema();

        self::assertSame(['reply', 'subject', 'html'], $schema['required']);
        self::assertFalse($schema['additionalProperties']);
    }
}
