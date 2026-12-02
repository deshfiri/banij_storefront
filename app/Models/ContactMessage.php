<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A message a visitor sent from the contact page.
 *
 * @property int $id
 * @property string $name
 * @property string $phone
 * @property string|null $email
 * @property string|null $subject
 * @property string $message
 * @property int|null $customer_id
 */
class ContactMessage extends Model
{
    protected $fillable = ['name', 'phone', 'email', 'subject', 'message', 'customer_id', 'emailed_at'];

    protected function casts(): array
    {
        return ['emailed_at' => 'datetime'];
    }
}
