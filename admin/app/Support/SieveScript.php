<?php

namespace App\Support;

use App\Models\MailRule;
use Illuminate\Support\Collection;

/** Turns the filters of a mailbox into the Sieve script Dovecot runs when a message arrives. */
class SieveScript
{
    /** @param  Collection<int, MailRule>  $rules */
    public static function build(Collection $rules): string
    {
        $lines = ['require ["fileinto", "imap4flags", "mailbox"];', ''];

        foreach ($rules->where('enabled', true)->sortBy('position') as $rule) {
            $tests = array_map(self::test(...), $rule->conditions);
            $actions = [];

            foreach ($rule->actions as $action) {
                $actions[] = match ($action['type']) {
                    'read' => 'addflag "\\\\Seen";',
                    'flag' => 'addflag "\\\\Flagged";',
                    'move' => 'fileinto :create '.self::quote($action['folder']).';',
                };
            }

            if (! $tests || ! $actions) {
                continue;
            }

            $lines[] = '# '.self::comment($rule->name);
            $lines[] = 'if '.($rule->match === 'any' ? 'anyof' : 'allof').' ('.implode(', ', $tests).') {';
            array_push($lines, ...array_map(fn ($a) => '    '.$a, $actions));
            $lines[] = '}';
            $lines[] = '';
        }

        return implode("\n", $lines);
    }

    /** @param  array{field:string, op:string, value:string}  $condition */
    private static function test(array $condition): string
    {
        $headers = $condition['field'] === 'to' ? '["to", "cc"]' : self::quote($condition['field']);

        return 'header :'.($condition['op'] === 'is' ? 'is' : 'contains').' '.$headers.' '.self::quote($condition['value']);
    }

    /** A Sieve string: line breaks and NUL cannot be in it, a backslash and a quote are escaped. */
    private static function quote(string $value): string
    {
        $value = str_replace(["\r", "\n", "\0"], ' ', $value);

        return '"'.str_replace(['\\', '"'], ['\\\\', '\\"'], $value).'"';
    }

    private static function comment(string $value): string
    {
        return trim(str_replace(["\r", "\n", "\0"], ' ', $value));
    }
}
