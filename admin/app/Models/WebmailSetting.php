<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** General settings of one mailbox. */
class WebmailSetting extends Model
{
    protected $fillable = ['mailbox_email', 'signature'];
}
