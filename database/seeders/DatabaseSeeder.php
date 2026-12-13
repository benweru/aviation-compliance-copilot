<?php

namespace Database\Seeders;

use App\Enums\Role;
use App\Models\Clause;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Artisan;

class DatabaseSeeder extends Seeder
{
    /**
     * Demo-only accounts (password: "password"). Never use these outside a demo.
     */
    public function run(): void
    {
        // One applicant account per demo pilot, so each applicant login sees only their own application.
        $users = [
            ['applicant@avco.test', 'Brian Otieno Omondi', Role::Applicant],
            ['applicant2@avco.test', 'Faith Njeri Mwangi', Role::Applicant],
            ['applicant3@avco.test', 'Hassan Ali Abdi', Role::Applicant],
            ['applicant4@avco.test', 'Lucy Chebet Kirui', Role::Applicant],
            ['applicant5@avco.test', 'Peter Kamau Ndegwa', Role::Applicant],
            ['applicant6@avco.test', 'Sharon Akinyi Odhiambo', Role::Applicant],
            ['applicant7@avco.test', 'Kevin Mutua Musyoka', Role::Applicant],
            ['applicant8@avco.test', 'Mercy Atieno Ouma', Role::Applicant],
            ['inspector@avco.test', 'Daniel Kiprop', Role::Inspector],
            ['admin@avco.test', 'Grace Wanjiku', Role::Admin],
        ];

        foreach ($users as [$email, $name, $role]) {
            $user = User::updateOrCreate(['email' => $email], [
                'name' => $name,
                'password' => 'password',
                'role' => $role,
            ]);
            $user->forceFill(['email_verified_at' => now()])->save();
        }

        // The compliance checks need the regulation clauses.
        if (Clause::count() === 0) {
            Artisan::call('avco:ingest-regulations', ['--no-embed' => true]);
        }

        $this->call(DemoApplicationsSeeder::class);
    }
}
