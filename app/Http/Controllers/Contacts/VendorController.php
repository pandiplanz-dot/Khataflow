<?php

namespace App\Http\Controllers\Contacts;

use App\Models\Contact;

class VendorController extends ContactController
{
    protected static function type(): string
    {
        return Contact::VENDOR;
    }
}
