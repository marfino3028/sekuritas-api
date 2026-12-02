<?php

namespace Database\Seeders;

use App\Models\Event;
use App\Models\MutualFund;
use App\Models\NavHistory;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed database demo platform reksa dana.
     *
     * Yang di-seed:
     * 1. Akun staf CMS (super_admin, admin, admin_ops, finance)
     * 2. 4 produk reksa dana demo HamzTech Manajer Investasi
     * 3. Histori NAV 1 tahun untuk setiap produk
     */
    public function run(): void
    {
        $this->seedAdminUsers();
        $this->seedMutualFunds();
        $this->seedEvents();

        // Data demo tambahan (artikel, nasabah + KYC/eKYC/portofolio/transaksi, leaderboard)
        $this->call([
            ArticleSeeder::class,
            NasabahSeeder::class,
            DemoAccountSeeder::class,   // member aktif + member baru (akun demo tetap)
            EventRegistrationSeeder::class,
        ]);

        $this->command->info('Database seeder selesai!');
        $adminPw = env('DEMO_ADMIN_PASSWORD') ? '(dari DEMO_ADMIN_PASSWORD)' : 'Admin@123456';
        $opsPw   = env('DEMO_OPS_PASSWORD') ? '(dari DEMO_OPS_PASSWORD)' : 'Ops@123456';
        $this->command->info("Login CMS: superadmin@mi-demo.id & admin@mi-demo.id / {$adminPw}");
        $this->command->info("Login CMS: ops@mi-demo.id & finance@mi-demo.id / {$opsPw}");
        $this->command->info('Event demo: HTM-NASABAH-BARU | HTM-INVESTASI-RUTIN | HTM-WEBINAR-LITERASI');
    }

    /**
     * Akun staf CMS — satu per role. Password dari env (DEMO_*_PASSWORD) bila diisi.
     *   superadmin@ & admin@  → DEMO_ADMIN_PASSWORD   (default Admin@123456)
     *   ops@ & finance@       → DEMO_OPS_PASSWORD     (default Ops@123456)
     */
    public const STAFF_ACCOUNTS = [
        ['email' => 'superadmin@mi-demo.id', 'name' => 'Super Admin',        'role' => User::ROLE_SUPER_ADMIN, 'phone' => '081234567890', 'pw' => 'admin'],
        ['email' => 'admin@mi-demo.id',      'name' => 'Admin HamzTech',          'role' => User::ROLE_ADMIN,       'phone' => '081234567892', 'pw' => 'admin'],
        ['email' => 'ops@mi-demo.id',        'name' => 'Admin Operasional',  'role' => User::ROLE_ADMIN_OPS,   'phone' => '081234567891', 'pw' => 'ops'],
        ['email' => 'finance@mi-demo.id',    'name' => 'Staf Finance',       'role' => User::ROLE_FINANCE,     'phone' => '081234567893', 'pw' => 'ops'],
    ];

    private function seedAdminUsers(): void
    {
        $passwords = [
            'admin' => env('DEMO_ADMIN_PASSWORD') ?: 'Admin@123456',
            'ops'   => env('DEMO_OPS_PASSWORD') ?: 'Ops@123456',
        ];

        foreach (self::STAFF_ACCOUNTS as $account) {
            User::firstOrCreate(
                ['email' => $account['email']],
                [
                    'name'              => $account['name'],
                    'phone'             => $account['phone'],
                    'password'          => Hash::make($passwords[$account['pw']]),
                    'role'              => $account['role'],
                    'status'            => User::STATUS_ACTIVE,
                    'email_verified_at' => Carbon::now(),
                ]
            );
        }

        $this->command->info(count(self::STAFF_ACCOUNTS) . ' akun staf CMS berhasil di-seed.');
    }

    /**
     * Seed 4 reksa dana demo HamzTech Manajer Investasi (fiktif).
     */
    private function seedMutualFunds(): void
    {
        // Produk fiktif untuk demo HamzTech Reksa Dana: angka NAB, AUM dan return hanya contoh.
        // base_nav = NAB ±1 tahun lalu (diturunkan dari return 1Y) untuk histori grafik.
        $navDate = Carbon::parse('2026-09-22');
        $manager = 'HamzTech Manajer Investasi (Demo)';

        $products = [
            [
                'fund_code'          => 'HOP',
                'name'               => 'HamzTech Obligasi Plus',
                'investment_manager' => $manager,
                'custodian_bank'     => 'Bank Kustodian Demo A',
                'fund_type'          => MutualFund::TYPE_FIXED_INCOME,
                'risk_level'         => 2,
                'nav_per_unit'       => 1845.312,
                'nav_date'           => $navDate,
                'min_subscription'   => 100000,
                'min_redemption_unit'=> 1,
                'management_fee'     => 1.25,
                'subscription_fee'   => 2.50,
                'redemption_fee'     => 1.00,
                'total_aum'          => 9875000000.0,
                'performance_1yr'    => 4.12,
                'performance_3yr'    => 12.4,
                'performance_ytd'    => 3.05,
                'is_syariah'         => false,
                'is_active'          => true,
                'description'        => 'HamzTech Obligasi Plus (produk demo) bertujuan memberikan tingkat pengembalian yang menarik dari Pasar Obligasi, Pasar Uang, dan sebagian kecil Pasar Saham dengan penekanan pada stabilitas. Kebijakan investasi: 80–98% Efek bersifat utang, 0–18% Efek bersifat ekuitas, 2–20% instrumen pasar uang.',
                'base_nav'           => 1772.292,
                'daily_change_pct'   => 0.03,
            ],
            [
                'fund_code'          => 'HPT',
                'name'               => 'HamzTech Pendapatan Tetap',
                'investment_manager' => $manager,
                'custodian_bank'     => 'Bank Kustodian Demo B',
                'fund_type'          => MutualFund::TYPE_FIXED_INCOME,
                'risk_level'         => 2,
                'nav_per_unit'       => 1532.8841,
                'nav_date'           => $navDate,
                'min_subscription'   => 100000,
                'min_redemption_unit'=> 1,
                'management_fee'     => 1.25,
                'subscription_fee'   => 2.50,
                'redemption_fee'     => 2.50,
                'total_aum'          => 18420000000.0,
                'performance_1yr'    => 5.08,
                'performance_3yr'    => 15.2,
                'performance_ytd'    => 3.88,
                'is_syariah'         => false,
                'is_active'          => true,
                'description'        => 'HamzTech Pendapatan Tetap (produk demo) bertujuan memberikan pendapatan yang stabil melalui investasi pada Efek bersifat utang berkualitas dan instrumen pasar uang. Kebijakan investasi: 80–100% Efek bersifat utang, 0–20% instrumen pasar uang.',
                'base_nav'           => 1458.765,
                'daily_change_pct'   => 0.02,
            ],
            [
                'fund_code'          => 'HPU',
                'name'               => 'HamzTech Pasar Uang',
                'investment_manager' => $manager,
                'custodian_bank'     => 'Bank Kustodian Demo A',
                'fund_type'          => MutualFund::TYPE_MONEY_MARKET,
                'risk_level'         => 1,
                'nav_per_unit'       => 1064.2215,
                'nav_date'           => $navDate,
                'min_subscription'   => 100000,
                'min_redemption_unit'=> 1,
                'management_fee'     => 0.50,
                'subscription_fee'   => 0.00,
                'redemption_fee'     => 0.00,
                'total_aum'          => 15230000000.0,
                'performance_1yr'    => 4.85,
                'performance_3yr'    => null,
                'performance_ytd'    => 3.92,
                'is_syariah'         => false,
                'is_active'          => true,
                'description'        => 'HamzTech Pasar Uang (produk demo) bertujuan menjaga nilai investasi awal sekaligus memberikan likuiditas tinggi, dengan penempatan 100% pada instrumen pasar uang dalam negeri, Efek bersifat utang berjangka waktu kurang dari 1 tahun, dan/atau deposito.',
                'base_nav'           => 1014.995,
                'daily_change_pct'   => 0.01,
            ],
            [
                'fund_code'          => 'HBO',
                'name'               => 'HamzTech Berimbang Optima',
                'investment_manager' => $manager,
                'custodian_bank'     => 'Bank Kustodian Demo B',
                'fund_type'          => MutualFund::TYPE_BALANCED,
                'risk_level'         => 3,
                'nav_per_unit'       => 1186.4472,
                'nav_date'           => $navDate,
                'min_subscription'   => 100000,
                'min_redemption_unit'=> 1,
                'management_fee'     => 3.00,
                'subscription_fee'   => 2.50,
                'redemption_fee'     => 2.50,
                'total_aum'          => 21640000000.0,
                'performance_1yr'    => 9.35,
                'performance_3yr'    => null,
                'performance_ytd'    => 6.41,
                'is_syariah'         => false,
                'is_active'          => true,
                'description'        => 'HamzTech Berimbang Optima (produk demo) bertujuan memberikan pertumbuhan nilai investasi jangka menengah dengan risiko terukur melalui alokasi seimbang pada saham, obligasi, dan instrumen pasar uang.',
                'base_nav'           => 1085.026,
                'daily_change_pct'   => -0.42,
            ],
        ];

        $riskByType = [
            MutualFund::TYPE_MONEY_MARKET => 1,
            MutualFund::TYPE_FIXED_INCOME => 2,
            MutualFund::TYPE_BALANCED     => 3,
            MutualFund::TYPE_EQUITY       => 5,
            MutualFund::TYPE_SHARIA       => 3,
        ];

        foreach ($products as $productData) {
            $baseNav   = $productData['base_nav'];
            $lastDaily = $productData['daily_change_pct'] ?? null;
            unset($productData['base_nav'], $productData['daily_change_pct']);

            // Profil risiko: nilai eksplisit bila ada, jika tidak derive dari jenis
            $productData['risk_level'] = $productData['risk_level']
                ?? ($riskByType[$productData['fund_type']] ?? 3);

            $fund = MutualFund::firstOrCreate(
                ['fund_code' => $productData['fund_code']],
                $productData
            );

            // Generate histori NAV 365 hari ke belakang
            $this->generateNavHistory($fund, $baseNav, (float) $productData['nav_per_unit'], $lastDaily);
        }

        $this->command->info(count($products) . ' produk reksa dana berhasil di-seed.');
    }

    /**
     * Generate histori NAV realistis selama 1 tahun.
     * Menggunakan random walk dengan tren naik sesuai fund type.
     *
     * @param MutualFund $fund
     * @param float      $startNav  NAV awal (1 tahun lalu)
     * @param float      $endNav    NAV saat ini
     * @param float|null $lastDaily Perubahan harian terakhir (%) — bila diisi, 2 titik terakhir
     *                              dikunci ke NAB & perubahan resmi agar cocok dengan situs klien.
     */
    private function generateNavHistory(MutualFund $fund, float $startNav, float $endNav, ?float $lastDaily = null): void
    {
        // Hitung volatilitas berdasarkan jenis reksa dana
        $volatilityMap = [
            MutualFund::TYPE_MONEY_MARKET => 0.0002, // Sangat stabil
            MutualFund::TYPE_FIXED_INCOME => 0.0015, // Stabil
            MutualFund::TYPE_BALANCED     => 0.0040, // Sedang
            MutualFund::TYPE_EQUITY       => 0.0080, // Tinggi
            MutualFund::TYPE_SHARIA       => 0.0060, // Menengah-tinggi
        ];

        $volatility = $volatilityMap[$fund->fund_type] ?? 0.003;
        $days       = 365;
        $navData    = [];
        $currentNav = $startNav;

        // Hitung daily drift agar mencapai endNav
        $totalReturn  = ($endNav - $startNav) / $startNav;
        $dailyDrift   = $totalReturn / $days;

        // Histori berakhir di tanggal NAB produk (bukan hari ini) agar cocok dengan "As of" situs klien
        $endDate = $fund->nav_date ? Carbon::parse($fund->nav_date) : Carbon::today();

        for ($i = $days; $i >= 0; $i--) {
            $date = $endDate->copy()->subDays($i);

            // Skip weekend (pasar tutup Sabtu & Minggu)
            if ($date->isWeekend()) continue;

            // Random walk dengan drift
            $randomChange = (mt_rand(-100, 100) / 100) * $volatility;
            $change       = $dailyDrift + $randomChange;
            $currentNav   = round($currentNav * (1 + $change), 4);

            // Pastikan NAV tidak negatif
            $currentNav = max($currentNav, 100.0);

            $navData[] = [
                'fund_id'      => $fund->id,
                'nav_date'     => $date->toDateString(),
                'nav_per_unit' => $currentNav,
            ];
        }

        $last = count($navData) - 1;
        if ($lastDaily !== null && $last >= 1) {
            $navData[$last]['nav_per_unit']     = round($endNav, 4);
            $navData[$last - 1]['nav_per_unit'] = round($endNav / (1 + $lastDaily / 100), 4);
        }

        // Hitung nav_change dan nav_change_pct
        $processedData = [];
        $prevNav       = $startNav;

        foreach ($navData as $entry) {
            $change    = $entry['nav_per_unit'] - $prevNav;
            $changePct = $prevNav > 0 ? round(($change / $prevNav) * 100, 4) : 0;

            $processedData[] = [
                'fund_id'        => $entry['fund_id'],
                'nav_date'       => $entry['nav_date'],
                'nav_per_unit'   => $entry['nav_per_unit'],
                'nav_change'     => round($change, 4),
                'nav_change_pct' => $changePct,
                'created_at'     => Carbon::now(),
                'updated_at'     => Carbon::now(),
            ];

            $prevNav = $entry['nav_per_unit'];
        }

        // Insert batch (upsert by fund_id + nav_date)
        foreach (array_chunk($processedData, 50) as $chunk) {
            NavHistory::upsert(
                $chunk,
                ['fund_id', 'nav_date'],
                ['nav_per_unit', 'nav_change', 'nav_change_pct', 'updated_at']
            );
        }
    }

    private function seedEvents(): void
    {
        $admin = User::where('role', 'super_admin')->first();

        // Promo contoh untuk demo. Tanggal dibuat relatif agar selalu aktif saat demo.
        $manager = 'HamzTech Manajer Investasi (Demo)';
        $events = [
            [
                'code'               => 'HTM-NASABAH-BARU',
                'name'               => 'Promo Nasabah Baru HamzTech Reksa Dana',
                'description'        => 'Buka rekening online dengan e-KTP dan lakukan pembelian pertama minimum Rp1.000.000 untuk mendapatkan bonus Unit Penyertaan. Promo contoh untuk demo.',
                'investment_manager' => $manager,
                'location'           => 'Online — Website & Aplikasi HamzTech Reksa Dana',
                'event_type'         => Event::TYPE_OTHER,
                'reward_quota'       => 100,
                'reward_description' => 'Bonus Unit Penyertaan senilai Rp50.000 untuk 100 investor baru pertama (1x per investor).',
                'max_participants'   => null,
                'start_at'           => Carbon::now()->subDay(), // sudah mulai
                'end_at'             => Carbon::now()->addDays(30),
                'is_active'          => true,
                'created_by'         => $admin?->id,
            ],
            [
                'code'               => 'HTM-INVESTASI-RUTIN',
                'name'               => 'Tantangan Investasi Rutin 3 Bulan',
                'description'        => 'Berinvestasi rutin setiap bulan selama 3 bulan di reksa dana pilihan Anda dan dapatkan hadiah top up unit. Promo contoh untuk demo.',
                'investment_manager' => $manager,
                'location'           => 'Online',
                'event_type'         => Event::TYPE_OTHER,
                'reward_quota'       => 200,
                'reward_description' => 'Top up Unit Penyertaan senilai Rp100.000 setelah 3 kali pembelian berturut-turut minimum Rp500.000.',
                'max_participants'   => null,
                'start_at'           => Carbon::now()->addDays(3),
                'end_at'             => Carbon::now()->addDays(45),
                'is_active'          => true,
                'created_by'         => $admin?->id,
            ],
            [
                'code'               => 'HTM-WEBINAR-LITERASI',
                'name'               => 'Webinar: Mulai Investasi Reksa Dana dari Rp100 Ribu',
                'description'        => 'Webinar literasi keuangan: mengenal jenis reksa dana, profil risiko, dan cara memilih produk yang sesuai tujuan keuangan.',
                'investment_manager' => $manager,
                'location'           => 'Zoom',
                'event_type'         => Event::TYPE_SEMINAR,
                'reward_quota'       => 100,
                'reward_description' => '100 peserta pertama yang membuka rekening mendapat top up Unit Penyertaan senilai Rp25.000.',
                'max_participants'   => 300,
                'start_at'           => Carbon::now()->addDays(7),
                'end_at'             => Carbon::now()->addDays(21),
                'is_active'          => true,
                'created_by'         => $admin?->id,
            ],
        ];

        foreach ($events as $eventData) {
            Event::updateOrCreate(['code' => $eventData['code']], $eventData);
        }

        $this->command->info('✓ Seeded 3 demo events.');
    }
}
