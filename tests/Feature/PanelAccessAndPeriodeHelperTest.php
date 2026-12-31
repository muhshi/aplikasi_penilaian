<?php

namespace Tests\Feature;

use App\Models\PeriodeTahun;
use App\Models\User;
use App\Support\PeriodeHelper;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PanelAccessAndPeriodeHelperTest extends TestCase
{
    use RefreshDatabase;

    public function test_inactive_user_cannot_access_admin_panel(): void
    {
        $panel = Filament::getPanel('admin');

        $inactive = User::factory()->create(['is_active' => false]);
        $active = User::factory()->create(['is_active' => true]);

        $this->assertFalse($inactive->canAccessPanel($panel));
        $this->assertTrue($active->canAccessPanel($panel));
    }

    public function test_periode_helper_resolves_periods_and_normalizes_month_and_phone(): void
    {
        PeriodeTahun::create([
            'tahun' => 2026,
            'is_active' => true,
            'periode_aktif' => ['Triwulan I', 'Triwulan II', 'Tahunan Penetapan'],
        ]);

        PeriodeHelper::clearCache();

        $this->assertSame(2026, PeriodeHelper::activeYear());
        $this->assertSame(
            ['Triwulan I', 'Triwulan II', 'Tahunan Penetapan'],
            PeriodeHelper::periodsForYear(2026)
        );
        $this->assertSame(
            ['Triwulan I', 'Triwulan II'],
            PeriodeHelper::nonAnnualPeriodsForYear(2026)
        );
        $this->assertSame(['1', 'Januari'], PeriodeHelper::monthAliases('Januari'));
        $this->assertSame(['Triwulan I'], PeriodeHelper::monthAliases('Triwulan I'));
        $this->assertSame('628123456789', PeriodeHelper::normalizeWhatsappPhone('0812-3456-789'));
        $this->assertSame('628123456789', PeriodeHelper::normalizeWhatsappPhone('+62 812 3456 789'));
        $this->assertNull(PeriodeHelper::normalizeWhatsappPhone(''));
    }
}
