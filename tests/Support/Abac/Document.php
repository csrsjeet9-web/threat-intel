<?php

declare(strict_types=1);

namespace Tests\Support\Abac;

use App\Authorization\Concerns\HasAccessControl;
use App\Authorization\Contracts\ProtectedResource;
use Illuminate\Database\Eloquent\Model;

/**
 * Test fixture: a protected resource. Your own models look the same.
 *
 * @property int $id
 * @property int|null $tenant_id
 * @property int|null $owner_id
 * @property string $title
 * @property string $classification
 * @property string $status
 * @property string|null $department
 * @property int $clearance_required
 */
class Document extends Model implements ProtectedResource
{
    use HasAccessControl;

    protected $table = 'abac_test_documents';

    // owner_id and tenant_id are set by trusted code only (never mass-assigned from a request).
    protected $fillable = ['title', 'classification', 'status', 'department', 'clearance_required'];

    public function accessResourceType(): string
    {
        return 'document';
    }

    /**
     * @return array<string, string>
     */
    public function accessAttributeColumns(): array
    {
        return [
            'id' => 'id',
            'owner_id' => 'owner_id',
            'tenant_id' => 'tenant_id',
            'classification' => 'classification',
            'status' => 'status',
            'department' => 'department',
            'clearance_required' => 'clearance_required',
        ];
    }
}
