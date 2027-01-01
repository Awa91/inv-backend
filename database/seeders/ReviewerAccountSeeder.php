<?php

namespace Database\Seeders;

use App\Models\Client;
use App\Models\Invoice;
use App\Models\User;
use App\Models\UserProfile;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;

class ReviewerAccountSeeder extends Seeder
{
    public function run(): void
    {
        $email = trim((string) env('REVIEWER_EMAIL', ''));
        $password = (string) env('REVIEWER_PASSWORD', '');

        if ($email === '' || $password === '') {
            $this->command?->warn(
                'Skipping ReviewerAccountSeeder: set REVIEWER_EMAIL and REVIEWER_PASSWORD in .env.'
            );

            return;
        }

        DB::transaction(function () use ($email, $password): void {
            $user = User::query()->updateOrCreate(
                ['email' => strtolower($email)],
                [
                    'name' => 'Play Store Reviewer',
                    'password' => Hash::make($password),
                    'email_verified_at' => now(),
                ]
            );

            UserProfile::query()->updateOrCreate(
                ['user_id' => $user->id],
                [
                    'full_name' => 'Play Store Reviewer',
                    'phone' => '+2348000000000',
                    'company_name' => 'Awa & Iosif Ltd',
                    'archived_email' => $user->email,
                    'account_deleted_at' => null,
                ]
            );

            // Keep media paths null unless matching files exist under storage/app/public/settings/{user_id}/
            $user->setting()->updateOrCreate(
                ['user_id' => $user->id],
                [
                    'company_name' => 'Awa & Iosif Ltd',
                    'theme' => 'system',
                    'brand_color' => '#10B981',
                    'currency' => 'NGN',
                    'issuer_name' => 'Play Store Reviewer',
                    'issuer_title' => 'Account Reviewer',
                    'account_name' => 'Awa & Iosif Ltd',
                    'account_number' => '0123456789',
                    'invoice_footer' => 'Sample invoice prepared for Google Play Console review.',
                    'locale' => 'en',
                    'logo_path' => null,
                    'signature_path' => null,
                ]
            );

            $clientAttributes = ['name' => 'Reviewer Demo Client'];
            if (Schema::hasColumn('clients', 'user_id')) {
                $clientAttributes['user_id'] = $user->id;
            }
            if (Schema::hasColumn('clients', 'email')) {
                $clientAttributes['email'] = 'client-reviewer@example.test';
            }

            $client = Client::query()->firstOrCreate(
                ['user_id' => $user->id, 'name' => 'Reviewer Demo Client'],
                $clientAttributes
            );

            $hasInvoiceNumber = Schema::hasColumn('invoices', 'invoice_number');
            $hasSubtotal = Schema::hasColumn('invoices', 'subtotal');
            $hasTaxTotal = Schema::hasColumn('invoices', 'tax_total');
            $hasTotal = Schema::hasColumn('invoices', 'total');

            $samples = [
                [
                    'invoice_number' => 'INV-REVIEW-001',
                    'title' => 'Reviewer Sample Invoice #1',
                    'status' => 'paid',
                    'due_date' => now()->addDays(14)->toDateString(),
                    'currency' => 'NGN',
                    'subtotal' => '100000.00',
                    'tax_total' => '7500.00',
                    'total' => '107500.00',
                    'company_name' => 'Awa & Iosif Ltd',
                    'brand_color' => '#10B981',
                    'issuer_name' => 'Play Store Reviewer',
                    'issuer_title' => 'Account Reviewer',
                    'account_name' => 'Awa & Iosif Ltd',
                    'account_number' => '0123456789',
                    'invoice_footer' => 'Frozen snapshot for PDF export verification.',
                    'notes' => 'Seeded sample invoice #1.',
                    'logo_path' => null,
                    'signature_path' => null,
                ],
                [
                    'invoice_number' => 'INV-REVIEW-002',
                    'title' => 'Reviewer Sample Invoice #2',
                    'status' => 'pending',
                    'due_date' => now()->addDays(30)->toDateString(),
                    'currency' => 'NGN',
                    'subtotal' => '250000.00',
                    'tax_total' => '18750.00',
                    'total' => '268750.00',
                    'company_name' => 'Awa & Iosif Ltd',
                    'brand_color' => '#10B981',
                    'issuer_name' => 'Play Store Reviewer',
                    'issuer_title' => 'Account Reviewer',
                    'account_name' => 'Awa & Iosif Ltd',
                    'account_number' => '0123456789',
                    'invoice_footer' => 'Frozen snapshot for PDF export verification.',
                    'notes' => 'Seeded sample invoice #2.',
                    'logo_path' => null,
                    'signature_path' => null,
                ],
            ];

            foreach ($samples as $sample) {
                $payload = [
                    'client_id' => $client->id,
                    'title' => $sample['title'],
                    'status' => $sample['status'],
                    'due_date' => $sample['due_date'],
                    'currency' => $sample['currency'],
                    'company_name' => $sample['company_name'],
                    'brand_color' => $sample['brand_color'],
                    'issuer_name' => $sample['issuer_name'],
                    'issuer_title' => $sample['issuer_title'],
                    'account_name' => $sample['account_name'],
                    'account_number' => $sample['account_number'],
                    'invoice_footer' => $sample['invoice_footer'],
                    'notes' => $sample['notes'],
                    'logo_path' => $sample['logo_path'],
                    'signature_path' => $sample['signature_path'],
                ];

                if ($hasSubtotal) {
                    $payload['subtotal'] = $sample['subtotal'];
                }
                if ($hasTaxTotal) {
                    $payload['tax_total'] = $sample['tax_total'];
                }
                if ($hasTotal) {
                    $payload['total'] = $sample['total'];
                }

                $lookup = $hasInvoiceNumber
                    ? ['user_id' => $user->id, 'invoice_number' => $sample['invoice_number']]
                    : ['user_id' => $user->id, 'title' => $sample['title']];

                if ($hasInvoiceNumber) {
                    $payload['invoice_number'] = $sample['invoice_number'];
                }

                Invoice::query()->updateOrCreate($lookup, $payload);
            }
        });
    }
}