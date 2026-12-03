<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Laravel\Sanctum\HasApiTokens;

#[Fillable(['employee_number', 'full_name', 'role'])]
class User extends Authenticatable
{
    use HasApiTokens, HasFactory;

    public function isAdmin(): bool
    {
        return $this->role === 'admin';
    }

    public function toPublic(): array
    {
        return [
            'id' => $this->id,
            'employee_number' => $this->employee_number,
            'full_name' => $this->full_name,
            'role' => $this->role,
        ];
    }
}
