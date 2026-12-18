<?php

namespace App\Services\Expert;

use App\Models\Expert;
use App\Models\ExpertOffice;
use App\Models\User;
use App\Services\Email\NotificationService;
use App\Support\ExpertStatus;
use App\Support\ProfessionalGroup;
use App\Support\Role;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class ExpertRegistrationService
{
    public function __construct(private NotificationService $notifications)
    {
    }

    /**
     * @param  array<string, mixed>  $userData
     * @param  array<string, mixed>  $expertData
     * @param  array<string, mixed>  $officeData
     */
    public function register(array $userData, array $expertData, array $officeData): Expert
    {
        return DB::transaction(function () use ($userData, $expertData, $officeData) {
            $user = User::query()->create([
                'name' => $userData['name'] ?? $expertData['company_name'],
                'email' => $userData['email'],
                'password' => Hash::make($userData['password']),
                'role' => Role::EXPERT,
                'is_active' => true,
            ]);

            $slugBase = Str::slug($expertData['company_name'] ?? ($userData['name'] ?? 'profil'));
            $expert = $this->createExpertWithUniqueSlug($user, $expertData, $slugBase);

            ExpertOffice::query()->create(array_merge($officeData, [
                'expert_id' => $expert->id,
                'is_primary' => $officeData['is_primary'] ?? true,
                'sort_order' => $officeData['sort_order'] ?? 0,
                'is_complimentary' => true,
                'billing_status' => ExpertOffice::BILLING_ACTIVE,
            ]));

            $this->notifications->sendExpertRegistrationWelcome($expert);
            $this->notifications->notifyAdminNewExpertRegistration($expert);

            return $expert->fresh(['user', 'offices']);
        });
    }

    /**
     * Natural person registration for Ad Interim / Future Owner (CV-based, not a company).
     *
     * @param  array<string, mixed>  $userData
     * @param  array<string, mixed>  $personData
     * @param  array<string, mixed>  $officeData
     */
    public function registerAdInterim(array $userData, array $personData, array $officeData): Expert
    {
        $first = trim((string) ($personData['contact_person_name'] ?? ''));
        $last = trim((string) ($personData['contact_person_last_name'] ?? ''));
        $display = trim($first.($last !== '' ? ' '.$last : ''));
        if ($display === '') {
            $display = 'Ad Interim';
        }

        return $this->register(
            $userData,
            array_merge($personData, [
                'company_name' => $display,
                'professional_group' => ProfessionalGroup::AD_INTERIM,
                'offers_buy' => (bool) ($personData['offers_buy'] ?? true),
                'offers_sell' => false,
            ]),
            $officeData
        );
    }

    /**
     * @param  array<string, mixed>  $expertData
     */
    private function createExpertWithUniqueSlug(User $user, array $expertData, string $slugBase): Expert
    {
        $slug = $this->uniqueSlug($slugBase);

        for ($attempt = 0; $attempt < 8; $attempt++) {
            try {
                return Expert::query()->create(array_merge($expertData, [
                    'user_id' => $user->id,
                    'slug' => $slug,
                    'email' => $expertData['email'] ?? $user->email,
                    'status' => ExpertStatus::PENDING,
                    'is_public' => false,
                ]));
            } catch (QueryException $e) {
                if (! $this->isDuplicateSlug($e) || $attempt === 7) {
                    throw $e;
                }
                $slug = $this->uniqueSlug($slugBase.'-'.($attempt + 1));
            }
        }

        throw new \RuntimeException('Profil-URL konnte nicht vergeben werden.');
    }

    private function isDuplicateSlug(QueryException $e): bool
    {
        $message = $e->getMessage();

        return str_contains($message, 'experts_slug')
            || (isset($e->errorInfo[1]) && (int) $e->errorInfo[1] === 1062 && str_contains($message, 'slug'));
    }

    private function uniqueSlug(string $base): string
    {
        $slug = $base !== '' ? $base : Str::random(8);
        $original = $slug;
        $counter = 1;

        // Unique index includes soft-deleted rows — ignore-deleted checks would still collide.
        while (Expert::withTrashed()->where('slug', $slug)->exists()) {
            $slug = $original.'-'.$counter;
            $counter++;
        }

        return $slug;
    }
}
