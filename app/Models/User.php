<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Spatie\Permission\Traits\HasRoles;

/**
 * @property string $name
 * @property string $email
 * @property string|null $phone
 * @property string $status
 * @property bool $otp_enabled
 * @property Student|null $student
 * @property Supervisor|null $supervisor
 * @property SiwesCoordinator|null $siwesCoordinator
 */
#[Fillable([
    'name',
    'email',
    'phone',
    'password',
    'status',
    'otp_enabled',
    'metadata',
    'email_verified_at',
])]
#[Hidden([
    'password',
    'remember_token',
])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, HasRoles, Notifiable;

    /**
     * Account status constants.
     */
    public const STATUS_ACTIVE = 'active';

    public const STATUS_SUSPENDED = 'suspended';

    /**
     * Regular users authenticate through the web guard.
     *
     * Supervisors, coordinators and students share
     * the same authentication provider.
     */
    protected string $guard_name = 'web';

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    #[\Override]
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'last_login_at' => 'datetime',
            'otp_enabled' => 'boolean',
            'metadata' => 'array',
            'password' => 'hashed',
        ];
    }

    /**
     * Associated student profile.
     */
    public function student(): HasOne
    {
        return $this->hasOne(Student::class);
    }

    /**
     * Associated supervisor profile.
     */
    public function supervisor(): HasOne
    {
        return $this->hasOne(Supervisor::class);
    }

    /**
     * Associated SIWES coordinator profile.
     */
    public function siwesCoordinator(): HasOne
    {
        return $this->hasOne(SiwesCoordinator::class);
    }

    /**
     * Determine whether the user account is active.
     */
    public function isActive(): bool
    {
        return $this->status === self::STATUS_ACTIVE;
    }

    /**
     * Determine whether the user has a student profile.
     */
    public function isStudent(): bool
    {
        return $this->student()->exists();
    }

    /**
     * Determine whether the user has a supervisor profile.
     */
    public function isSupervisor(): bool
    {
        return $this->supervisor()->exists();
    }

    /**
     * Determine whether the user has a coordinator profile.
     */
    public function isCoordinator(): bool
    {
        return $this->siwesCoordinator()->exists();
    }

    /**
     * Determine whether the user holds both supervisor
     * and coordinator appointments.
     */
    public function isSupervisorAndCoordinator(): bool
    {
        return $this->isSupervisor()
            && $this->isCoordinator();
    }

    /**
     * Determine whether the user can access
     * the supervisor portal.
     */
    public function canAccessSupervisorPortal(): bool
    {
        return $this->isActive()
            && $this->hasRole('supervisor')
            && $this->supervisor()
                ->where('status', Supervisor::STATUS_ACTIVE)
                ->exists();
    }

    /**
     * Determine whether the user can access
     * the coordinator portal.
     */
    public function canAccessCoordinatorPortal(): bool
    {
        return $this->isActive()
            && $this->hasRole('coordinator')
            && $this->siwesCoordinator()
                ->where('status', SiwesCoordinator::STATUS_ACTIVE)
                ->exists();
    }

    /**
     * Determine whether the user can access
     * the student portal.
     */
    public function canAccessStudentPortal(): bool
    {
        return $this->isActive()
            && $this->student()->exists();
    }

    /**
     * Determine whether the account is authorized
     * to access a particular portal.
     */
    public function canAccessPortal(string $portal): bool
    {
        return match ($portal) {
            'supervisor' => $this->canAccessSupervisorPortal(),

            'coordinator' => $this->canAccessCoordinatorPortal(),

            'student' => $this->canAccessStudentPortal(),

            default => false,
        };
    }

    /**
     * Retrieve all portals accessible to this user.
     *
     * @return array<int, string>
     */
    public function availablePortals(): array
    {
        $portals = [];

        if ($this->canAccessSupervisorPortal()) {
            $portals[] = 'supervisor';
        }

        if ($this->canAccessCoordinatorPortal()) {
            $portals[] = 'coordinator';
        }

        if ($this->canAccessStudentPortal()) {
            $portals[] = 'student';
        }

        return $portals;
    }

    /**
     * Determine whether the account can access
     * more than one portal.
     */
    public function hasMultiplePortals(): bool
    {
        return count($this->availablePortals()) > 1;
    }

    /**
     * Retrieve the user's profile photograph URL.
     */
    public function profilePhotoUrl(): ?string
    {
        $path = $this->metadata['profile_photo_path'] ?? null;

        return filled($path)
            ? route('profile.photo', $this, absolute: false)
            : null;
    }

    /**
     * Retrieve a short-lived URL for rendering the user's profile photograph.
     */
    public function profilePhotoSignedUrl(): ?string
    {
        $path = $this->metadata['profile_photo_path'] ?? null;

        if (! is_string($path) || ! str_starts_with($path, 'profile-photos/')) {
            return null;
        }

        if (! Storage::disk('public')->exists($path)) {
            return null;
        }

        return URL::temporarySignedRoute(
            'profile.photo.signed',
            now()->addMinutes(15),
            ['user' => $this],
        );
    }

    /**
     * Retrieve the user's profile photograph as an inline data URI.
     */
    public function profilePhotoDataUri(): ?string
    {
        $path = $this->metadata['profile_photo_path'] ?? null;

        if (! is_string($path) || ! str_starts_with($path, 'profile-photos/')) {
            return null;
        }

        $disk = Storage::disk('public');
        if (! $disk->exists($path)) {
            return null;
        }

        $mimeType = $disk->mimeType($path);
        $mimeType = in_array($mimeType, ['image/jpeg', 'image/png', 'image/webp'], true)
            ? $mimeType
            : match (strtolower(pathinfo($path, PATHINFO_EXTENSION))) {
                'jpg', 'jpeg' => 'image/jpeg',
                'png' => 'image/png',
                'webp' => 'image/webp',
                default => null,
            };

        if ($mimeType === null) {
            return null;
        }

        return 'data:'.$mimeType.';base64,'.base64_encode($disk->get($path));
    }
}
