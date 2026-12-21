<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/** General settings of one mailbox. */
class WebmailSetting extends Model
{
    use HasFactory;

    /** What a swipe on a message can do on a phone. */
    public const SWIPE_ACTIONS = ['delete', 'archive', 'unread', 'star', 'spam', 'none'];

    public const SWIPE_DEFAULTS = ['right' => 'delete', 'left' => 'unread'];

    protected $fillable = ['mailbox_email', 'signature', 'swipe_right', 'swipe_left'];

    /** @return array{right:string, left:string} */
    public static function swipeFor(string $email): array
    {
        $row = static::where('mailbox_email', $email)->first(['swipe_right', 'swipe_left']);

        return [
            'right' => $row?->swipe_right ?? self::SWIPE_DEFAULTS['right'],
            'left' => $row?->swipe_left ?? self::SWIPE_DEFAULTS['left'],
        ];
    }
}
