<?php

namespace App\Http\Controllers\Expert;

use App\Http\Controllers\Controller;
use App\Models\ExpertMedia;
use App\Services\Email\NotificationService;
use App\Support\ProfessionalGroup;
use App\Support\TextLines;
use App\Support\UrlNormalizer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;

class ProfileController extends Controller
{
    public function __construct(private NotificationService $notifications)
    {
    }

    public function edit(): View
    {
        $expert = Auth::user()?->resolvePortalExpert();

        return view('expert.profile.edit', [
            'expert' => $expert,
            'media' => $expert?->media ?? collect(),
            'professionalGroups' => ProfessionalGroup::labels(),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $expert = Auth::user()?->resolvePortalExpert();

        if ($expert === null) {
            abort(403);
        }

        UrlNormalizer::mergeRequest($request, ['website', 'website_crawl_url', 'video_url']);

        $isInterim = $expert->isAdInterim()
            || ($request->input('professional_group') === ProfessionalGroup::AD_INTERIM);

        $validated = $request->validate([
            'company_name' => [$isInterim ? 'nullable' : 'required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255'],
            'billing_email' => ['nullable', 'email', 'max:255'],
            'billing_name' => ['nullable', 'string', 'max:255'],
            'billing_address_line' => ['nullable', 'string', 'max:255'],
            'billing_postal_code' => ['nullable', 'string', 'max:20'],
            'billing_city' => ['nullable', 'string', 'max:120'],
            'phone' => ['nullable', 'string', 'max:50'],
            'website' => ['nullable', 'url', 'max:500'],
            'description' => ['nullable', 'string'],
            'services_text' => ['nullable', 'string'],
            'offers_buy' => ['nullable', 'boolean'],
            'offers_sell' => ['nullable', 'boolean'],
            'professional_group' => ['nullable', 'in:'.implode(',', ProfessionalGroup::all())],
            'logo_position' => ['nullable', 'in:left,center,right'],
            'contact_person_name' => [$isInterim ? 'required' : 'nullable', 'string', 'max:120'],
            'contact_person_last_name' => [$isInterim ? 'required' : 'nullable', 'string', 'max:120'],
            'website_crawl_url' => ['nullable', 'url', 'max:500'],
            'crawl_enabled' => ['nullable', 'boolean'],
            'video_url' => ['nullable', 'url', 'max:500'],
            'experience_areas' => ['nullable', 'string', 'max:5000'],
            'diplomas' => ['nullable', 'string', 'max:5000'],
            'interim_criteria' => ['nullable', 'string', 'max:5000'],
            'equity_capital' => ['nullable', 'string', 'max:120'],
            'public_name_visible' => ['nullable', 'boolean'],
            'investor_search_region' => ['nullable', 'string', 'max:2000'],
            'investor_search_industry' => ['nullable', 'string', 'max:2000'],
            'investor_budget' => ['nullable', 'string', 'max:2000'],
            'location_scope' => ['nullable', 'in:switzerland,canton,abroad,both'],
            'logo' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp,gif', 'max:4096'],
            'cv_file' => ['nullable', 'file', 'mimes:pdf', 'max:8192'],
            'contact_photo' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp,gif', 'max:4096'],
            'remove_contact_photo' => ['nullable', 'boolean'],
            'gallery' => ['nullable', 'array', 'max:6'],
            'gallery.*' => ['file', 'mimes:jpg,jpeg,png,webp,gif', 'max:4096'],
            'remove_media' => ['nullable', 'array'],
            'remove_media.*' => ['integer'],
        ]);

        $firstName = trim((string) ($validated['contact_person_name'] ?? ''));
        $lastName = trim((string) ($validated['contact_person_last_name'] ?? ''));
        $companyName = trim((string) ($validated['company_name'] ?? ''));
        if ($isInterim) {
            $companyName = trim($firstName.' '.$lastName) ?: ($companyName !== '' ? $companyName : (string) $expert->company_name);
        }

        $data = [
            'company_name' => $companyName,
            'email' => $validated['email'],
            'billing_email' => $validated['billing_email'] ?? null,
            'billing_name' => $validated['billing_name'] ?? null,
            'billing_address_line' => $validated['billing_address_line'] ?? null,
            'billing_postal_code' => $validated['billing_postal_code'] ?? null,
            'billing_city' => $validated['billing_city'] ?? null,
            'phone' => $validated['phone'] ?? null,
            'website' => $validated['website'] ?? null,
            'video_url' => $validated['video_url'] ?? null,
            'description' => $validated['description'] ?? null,
            'services_text' => $validated['services_text'] ?? null,
            'offers_buy' => $isInterim ? false : $request->boolean('offers_buy'),
            'offers_sell' => $isInterim ? false : $request->boolean('offers_sell'),
            'professional_group' => $validated['professional_group'] ?? ProfessionalGroup::MA_SPECIALIST,
            'logo_position' => $isInterim ? 'left' : ($validated['logo_position'] ?? 'left'),
            'contact_person_name' => $firstName !== '' ? $firstName : null,
            'contact_person_last_name' => $lastName !== '' ? $lastName : null,
            'website_crawl_url' => $validated['website_crawl_url'] ?? null,
            'crawl_enabled' => $isInterim ? false : $request->boolean('crawl_enabled'),
            'experience_areas' => TextLines::fromInput($validated['experience_areas'] ?? null),
            'diplomas' => TextLines::fromInput($validated['diplomas'] ?? null),
            'interim_criteria' => TextLines::fromInput($validated['interim_criteria'] ?? null),
            'equity_capital' => $validated['equity_capital'] ?? null,
            'public_name_visible' => (($validated['professional_group'] ?? $expert->professional_group) === ProfessionalGroup::INVESTOR)
                ? $request->boolean('public_name_visible')
                : true,
            'investor_search_region' => $validated['investor_search_region'] ?? null,
            'investor_search_industry' => $validated['investor_search_industry'] ?? null,
            'investor_budget' => $validated['investor_budget'] ?? null,
            'location_scope' => $validated['location_scope'] ?? ($expert->location_scope ?: 'switzerland'),
        ];

        $logoUpdated = false;

        if (! $isInterim && $request->hasFile('logo') && $request->file('logo')->isValid()) {
            if ($expert->logo_path) {
                Storage::disk('public')->delete($expert->logo_path);
            }

            Storage::disk('public')->makeDirectory('experts/logos');
            $data['logo_path'] = $request->file('logo')->store('experts/logos', 'public');
            $data['logo_locked'] = true; // preserve manual upload against later auto-discovery
            $logoUpdated = true;
        } elseif (! $isInterim && $request->hasFile('logo')) {
            return back()
                ->withInput()
                ->with('error', 'Logo-Upload fehlgeschlagen. Bitte eine gültige Bilddatei (JPG, PNG, WebP, max. 4 MB) wählen.');
        }

        if ($request->hasFile('cv_file') && $request->file('cv_file')->isValid()) {
            if ($expert->cv_path) {
                Storage::disk('public')->delete($expert->cv_path);
            }
            Storage::disk('public')->makeDirectory('experts/cv');
            $data['cv_path'] = $request->file('cv_file')->store('experts/cv', 'public');
        } elseif ($request->hasFile('cv_file')) {
            return back()
                ->withInput()
                ->with('error', 'CV-Upload fehlgeschlagen. Bitte eine PDF-Datei (max. 8 MB) wählen.');
        }

        if ($request->boolean('remove_contact_photo') && $expert->contact_photo_path) {
            Storage::disk('public')->delete($expert->contact_photo_path);
            $data['contact_photo_path'] = null;
        }

        if ($request->hasFile('contact_photo') && $request->file('contact_photo')->isValid()) {
            if ($expert->contact_photo_path) {
                Storage::disk('public')->delete($expert->contact_photo_path);
            }
            Storage::disk('public')->makeDirectory('experts/contacts');
            $data['contact_photo_path'] = $request->file('contact_photo')->store('experts/contacts', 'public');
        } elseif ($request->hasFile('contact_photo')) {
            return back()
                ->withInput()
                ->with('error', 'Foto-Upload fehlgeschlagen. Bitte eine gültige Bilddatei (JPG, PNG, WebP, max. 4 MB) wählen.');
        }

        $expert->update($data);

        // Remove selected gallery images
        $removeIds = collect($request->input('remove_media', []))
            ->map(fn ($id) => (int) $id)
            ->filter();

        if ($removeIds->isNotEmpty()) {
            $toRemove = ExpertMedia::query()
                ->where('expert_id', $expert->id)
                ->whereIn('id', $removeIds)
                ->get();

            foreach ($toRemove as $media) {
                Storage::disk('public')->delete($media->path);
                $media->delete();
            }
        }

        // Optional gallery uploads (max 6 total)
        if ($request->hasFile('gallery')) {
            $currentCount = ExpertMedia::query()->where('expert_id', $expert->id)->count();
            $slots = max(0, 6 - $currentCount);
            $sort = (int) ExpertMedia::query()->where('expert_id', $expert->id)->max('sort_order');

            Storage::disk('public')->makeDirectory('experts/gallery');

            foreach (array_slice($request->file('gallery'), 0, $slots) as $file) {
                if (! $file || ! $file->isValid()) {
                    continue;
                }
                $sort++;
                ExpertMedia::query()->create([
                    'expert_id' => $expert->id,
                    'path' => $file->store('experts/gallery', 'public'),
                    'sort_order' => $sort,
                ]);
            }
        }

        $this->notifications->notifyAdminPlatformChange(
            'Profil aktualisiert',
            $expert->company_name.' hat das Expertenprofil aktualisiert.',
            route('admin.experts.show', $expert)
        );

        $message = $logoUpdated
            ? 'Profil und Medien gespeichert.'
            : 'Profil gespeichert.';

        return back()->with('success', $message);
    }
}
