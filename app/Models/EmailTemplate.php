<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A customer e-mail customized by the team (see App\Support\EmailTemplates for the defaults). */
class EmailTemplate extends Model
{
    protected $fillable = ['key', 'subject', 'body', 'button_label', 'user_id'];
}
