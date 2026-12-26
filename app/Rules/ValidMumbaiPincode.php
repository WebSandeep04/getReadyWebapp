<?php

namespace App\Rules;

use Illuminate\Contracts\Validation\Rule;

class ValidMumbaiPincode implements Rule
{
    protected $message = 'Please enter a valid 6-digit pincode.';

    public function passes($attribute, $value)
    {
        // In local/development/testing environments, allow any valid 6-digit Indian pincode (e.g., Kanpur, Mumbai, etc.)
        if (app()->environment(['local', 'development', 'testing'])) {
            if (!preg_match('/^\d{6}$/', (string) $value)) {
                $this->message = 'Please enter a valid 6-digit pincode.';
                return false;
            }
            return true;
        }

        // In production, restrict to Mumbai pincodes (400xxx / 401xxx)
        if (!preg_match('/^40[01]\d{3}$/', (string) $value)) {
            $this->message = 'Currently only Mumbai (400/401...) pincodes are supported.';
            return false;
        }

        return true;
    }

    public function message()
    {
        return $this->message;
    }
}
