<?php

namespace App\Http\Controllers\Contacts;

use App\Models\Contact;

class CustomerController extends ContactController
{
    protected static function type(): string
    {
        return Contact::CUSTOMER;
    }
}
