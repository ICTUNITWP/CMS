<?php

namespace App\Models;

use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    use HasFactory, Notifiable;

    protected $fillable = [
        'name', 'email', 'username', 'password', 'role_id', 'admin_scope', 'floor_id',
        'division_id', 'department_id', 'phone', 'specialty', 'is_active', 'failed_login_attempts', 'created_by',
    ];

    protected $hidden = ['password', 'remember_token'];

    public function createdBy()
    {
        return $this->belongsTo(
            User::class,
            'created_by'
        );
    }

    public function createdUsers()
    {
        return $this->hasMany(
            User::class,
            'created_by'
        );
    }
    
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
            'failed_login_attempts' => 'integer',
        ];
    }

    public function role()
    {
        return $this->belongsTo(Role::class);
    }

    public function department()
    {
        return $this->belongsTo(Department::class);
    }

    public function isSuperAdmin(): bool
    {
        return $this->role?->code === 'sup_admin';
    }

    public function isSystemAdmin(): bool
    {
        return $this->role?->code === Role::SYSTEM_ADMIN;
    }

    public function isAdministrator(): bool
    {
        return $this->role?->code === Role::ADMINISTRATOR;
    }

    public function isItAdministrator(): bool
    {
        return $this->isAdministrator()
            && $this->admin_scope === 'IT';
    }

    public function canManageEscalations(): bool
    {
        return $this->isItAdministrator()
            || $this->isAssignOfficer();
    }
    
    public function isAssignOfficer(): bool
    {
        return $this->role?->code === Role::ASSIGN_OFFICER;
    }

    public function isTechnicalOfficer(): bool
    {
        return $this->role?->code === Role::TECHNICAL_OFFICER;
    }

    public function isMinistryUser(): bool
    {
        return $this->role?->code === Role::MINISTRY_USER;
    }

    public function requestsSubmitted()
    {
        return $this->hasMany(BreakdownRequest::class, 'requested_by');
    }

    public function requestsAssignedToMe()
    {
        return $this->hasMany(BreakdownRequest::class, 'assigned_to');
    }

    public function assignmentsAsOfficer()
    {
        return $this->hasMany(Assignment::class, 'assign_officer_id');
    }

    public function officerAssignmentsAsTechnician()
    {
        return $this->hasMany(OfficerAssignment::class, 'technical_officer_id');
    }

    public function floor()
    {
        return $this->belongsTo(Floor::class);
    }

    public function division()
    {
        return $this->belongsTo(Division::class);
    }
}
