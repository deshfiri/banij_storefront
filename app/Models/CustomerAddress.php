<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A delivery address a customer saved, offered again at checkout.
 *
 * @property int $id
 * @property int $customer_id
 * @property string|null $label
 * @property string $name
 * @property string $phone
 * @property string $line1
 * @property string|null $line2
 * @property string $city
 * @property string|null $district
 * @property string|null $postcode
 * @property bool $is_default
 * @property string|null $area_id the most specific delivery area chosen
 * @property list<string>|null $area_path the ids that led to it, in order: district and area, or the older division, district, upazila
 */
class CustomerAddress extends Model
{
    protected $fillable = ['label', 'name', 'phone', 'line1', 'line2', 'city', 'district', 'postcode', 'is_default', 'area_id', 'area_path'];

    protected function casts(): array
    {
        return ['is_default' => 'boolean', 'area_path' => 'array'];
    }

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /** The address on one line, as a list shows it. */
    public function oneLine(): string
    {
        return implode(', ', array_filter([$this->line1, $this->line2, $this->city, $this->district, $this->postcode], static fn ($part) => is_string($part) && $part !== ''));
    }

    /**
     * A delivery-area path as a form sent it (a JSON list of area ids), or null
     * when it is not one: at most three ids, each in the ERP's area-id shape.
     *
     * @return list<string>|null
     */
    public static function areaPath(mixed $json): ?array
    {
        $path = is_string($json) ? json_decode($json, true) : null;

        if (! is_array($path) || $path === [] || count($path) > 3) {
            return null;
        }

        foreach ($path as $id) {
            if (! is_string($id) || preg_match('/^(area|division|district|upazila|union):[A-Za-z0-9-]{1,32}:[A-Za-z0-9]{1,32}$/', $id) !== 1) {
                return null;
            }
        }

        return array_values($path);
    }
}
