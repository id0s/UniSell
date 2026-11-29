<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PaymentGateway extends Model
{
    public const CODE_MOCK = 'mock';
    public const CODE_TRIPAY = 'tripay';
    public const CODE_DUITKU = 'duitku';
    public const CODE_MIDTRANS = 'midtrans';
    public const CODE_XENDIT = 'xendit';
    public const CODE_SHOPEEPAY = 'shopeepay';
    public const CODE_QRIS_STATIC = 'qris_static';

    protected $fillable = [
        'code',
        'name',
        'is_active',
        'is_sandbox',
        'fee_customer_va',
        'credentials',
        'health_status',
        'health_message',
        'last_tested_at',
    ];

    protected $hidden = [
        'credentials',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'is_sandbox' => 'boolean',
            'fee_customer_va' => 'boolean',
            'credentials' => 'encrypted:array',
            'last_tested_at' => 'datetime',
        ];
    }

    public function hasCredentials(): bool
    {
        if ($this->code === self::CODE_MOCK) {
            return true;
        }

        $creds = $this->credentials;
        if (! is_array($creds) || empty($creds)) {
            return false;
        }

        foreach ($creds as $val) {
            if (is_string($val) && trim($val) !== '') {
                return true;
            }
        }

        return false;
    }
}
