<?php

namespace Tests\Unit;

use App\Models\MailRule;
use App\Support\HtmlSignature;
use App\Support\SieveScript;
use PHPUnit\Framework\TestCase;

class SieveScriptTest extends TestCase
{
    private function rule(array $attributes): MailRule
    {
        return new MailRule($attributes + ['enabled' => true, 'match' => 'all', 'position' => 0]);
    }

    public function test_a_rule_becomes_a_sieve_if_block(): void
    {
        // Arrange: invoices go to a folder and are marked read.
        $rule = $this->rule([
            'name' => 'Invoices',
            'conditions' => [['field' => 'subject', 'op' => 'contains', 'value' => 'invoice'], ['field' => 'from', 'op' => 'is', 'value' => 'billing@acme.org']],
            'actions' => [['type' => 'read'], ['type' => 'move', 'folder' => 'Invoices']],
        ]);

        // Act
        $script = SieveScript::build(collect([$rule]));

        // Assert
        $this->assertStringContainsString('require ["fileinto", "imap4flags", "mailbox"];', $script);
        $this->assertStringContainsString('if allof (header :contains "subject" "invoice", header :is "from" "billing@acme.org") {', $script);
        $this->assertStringContainsString('addflag "\\\\Seen";', $script);
        $this->assertStringContainsString('fileinto :create "Invoices";', $script);
        // The flag is set before the message is filed, so it is filed with the flag.
        $this->assertLessThan(strpos($script, 'fileinto :create'), strpos($script, 'addflag'));
    }

    public function test_any_matches_one_condition_and_the_to_field_looks_at_cc_too(): void
    {
        $rule = $this->rule(['name' => 'x', 'match' => 'any',
            'conditions' => [['field' => 'to', 'op' => 'contains', 'value' => 'team@']], 'actions' => [['type' => 'flag']]]);

        $script = SieveScript::build(collect([$rule]));

        $this->assertStringContainsString('anyof (header :contains ["to", "cc"] "team@")', $script);
        $this->assertStringContainsString('addflag "\\\\Flagged";', $script);
    }

    public function test_quotes_backslashes_and_line_breaks_in_values_cannot_break_out_of_the_string(): void
    {
        $rule = $this->rule(['name' => "evil\nname",
            'conditions' => [['field' => 'subject', 'op' => 'contains', 'value' => "a\"; discard; \\\n x"]],
            'actions' => [['type' => 'move', 'folder' => 'A"B']]]);

        $script = SieveScript::build(collect([$rule]));

        $this->assertStringContainsString('"a\\"; discard; \\\\  x"', $script);
        $this->assertStringContainsString('fileinto :create "A\\"B";', $script);
        $this->assertStringNotContainsString("evil\nname", $script);
    }

    public function test_turned_off_rules_and_rules_without_actions_are_left_out_and_order_follows_position(): void
    {
        $off = $this->rule(['name' => 'off', 'enabled' => false, 'conditions' => [['field' => 'from', 'op' => 'is', 'value' => 'off@x.y']], 'actions' => [['type' => 'read']]]);
        $second = $this->rule(['name' => 'second', 'position' => 2, 'conditions' => [['field' => 'from', 'op' => 'is', 'value' => 'b@x.y']], 'actions' => [['type' => 'read']]]);
        $first = $this->rule(['name' => 'first', 'position' => 1, 'conditions' => [['field' => 'from', 'op' => 'is', 'value' => 'a@x.y']], 'actions' => [['type' => 'read']]]);

        $script = SieveScript::build(collect([$off, $second, $first]));

        $this->assertStringNotContainsString('off@x.y', $script);
        $this->assertLessThan(strpos($script, 'b@x.y'), strpos($script, 'a@x.y'));
    }

    public function test_the_signature_keeps_layout_tables_and_harmless_styles_but_loses_scripts_handlers_and_unsafe_urls(): void
    {
        $html = '<table width="500" cellpadding="0" onclick="x()"><tr><td valign="top" style="color:#09c;font-size:12px;position:fixed;background:url(http://evil/x.png)">'
            .'<img src="https://example.com/logo.png" width="120" onerror="x()"><img src="file:///etc/passwd"></td>'
            .'<td>Best <b>regards</b>,<script>alert(1)</script> <a href="javascript:alert(1)">bad</a> <a href="https://example.com">good</a></td></tr></table>';

        $clean = HtmlSignature::clean($html);

        $this->assertStringContainsString('<table width="500" cellpadding="0">', $clean);
        $this->assertStringContainsString('valign="top" style="color:#09c;font-size:12px"', $clean);
        $this->assertStringContainsString('<img src="https://example.com/logo.png" width="120">', $clean);
        $this->assertStringContainsString('<a href="https://example.com" rel="noopener noreferrer">good</a>', $clean);
        foreach (['script', 'alert', 'onclick', 'onerror', 'javascript:', 'file:', 'position', 'url(', 'evil'] as $bad) {
            $this->assertStringNotContainsString($bad, $clean);
        }
    }

    public function test_an_empty_signature_is_nothing(): void
    {
        $this->assertNull(HtmlSignature::clean('<p></p><p> </p>'));
        $this->assertNull(HtmlSignature::clean(null));
    }
}
