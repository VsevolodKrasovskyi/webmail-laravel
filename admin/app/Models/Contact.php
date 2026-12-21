<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/** An address saved in the address book of one mailbox (any address, not only this server's). */
class Contact extends Model
{
    use HasFactory;

    protected $fillable = ['mailbox_email', 'email', 'name'];
}
