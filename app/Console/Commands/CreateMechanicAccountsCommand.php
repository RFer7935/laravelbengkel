<?php

namespace App\Console\Commands;

use App\Models\Employee;
use App\Models\Role;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class CreateMechanicAccountsCommand extends Command
{
    protected $signature = 'employees:create-mechanic-accounts
                            {--password= : Password untuk akun mekanik baru (wajib)}
                            {--dry-run : Tampilkan apa yang akan dilakukan tanpa menulis data}';

    protected $description = 'Buat akun login (role: pegawai) untuk mekanik/montir yang belum memiliki akun';

    public function handle(): int
    {
        $password = $this->option('password');
        if (!$password) {
            $this->error('--password wajib diisi.');
            $this->line('Contoh: php artisan employees:create-mechanic-accounts --password=rahasia123');
            $this->line('Gunakan --dry-run untuk melihat apa yang akan dibuat tanpa menulis data.');

            return Command::FAILURE;
        }

        $isDryRun = (bool) $this->option('dry-run');

        $pegawaiRole = Role::where('name', 'pegawai')->first();
        if (!$pegawaiRole) {
            $this->error('Role "pegawai" tidak ditemukan. Jalankan seeder role terlebih dahulu.');

            return Command::FAILURE;
        }

        $mechanics = Employee::query()
            ->where('is_active', true)
            ->whereNull('user_id')
            ->where(function ($q) {
                $q->whereRaw('LOWER(position) LIKE ?', ['%mekanik%'])
                    ->orWhereRaw('LOWER(position) LIKE ?', ['%montir%']);
            })
            ->orderBy('id')
            ->get();

        if ($mechanics->isEmpty()) {
            $this->info('0 dibuat.');

            return Command::SUCCESS;
        }

        $rows = [];
        $created = 0;

        foreach ($mechanics as $employee) {
            $username = $this->buildUsername($employee->name);

            $rows[] = [
                'ID' => $employee->id,
                'Nama' => $employee->name,
                'Posisi' => $employee->position,
                'Username' => $username,
            ];
        }

        $headers = ['ID', 'Nama', 'Posisi', 'Username'];
        $this->table($headers, $rows);

        if ($isDryRun) {
            $this->info('DRY RUN — tidak ada data yang ditulis. Password tidak pernah dicetak.');
            $this->info('0 dibuat.');

            return Command::SUCCESS;
        }

        DB::transaction(function () use ($mechanics, $pegawaiRole, $password, &$created) {
            foreach ($mechanics as $employee) {
                $username = $this->buildUsername($employee->name);

                $user = User::create([
                    'role_id' => $pegawaiRole->id,
                    'name' => $employee->name,
                    'username' => $username,
                    'email' => $username . '@bengkel.local',
                    'password' => Hash::make($password),
                    'is_active' => true,
                ]);

                $employee->update(['user_id' => $user->id]);
                $created++;
            }
        });

        $this->info("{$created} akun berhasil dibuat.");

        return Command::SUCCESS;
    }

    private function buildUsername(string $fullName): string
    {
        $name = $fullName;
        foreach (['pak', 'bu', 'mas'] as $prefix) {
            if (stripos($name, $prefix . ' ') === 0) {
                $name = substr($name, strlen($prefix) + 1);
                break;
            }
        }

        $firstName = explode(' ', trim($name))[0] ?? $name;
        $base = Str::ascii(strtolower($firstName));
        $username = $base . '_bengkel';

        if (!User::where('username', $username)->exists()) {
            return $username;
        }

        $i = 2;
        while (User::where('username', $base . '_bengkel' . $i)->exists()) {
            $i++;
        }

        return $base . '_bengkel' . $i;
    }
}
