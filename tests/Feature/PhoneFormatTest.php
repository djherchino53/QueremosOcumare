<?php

namespace Tests\Feature;

use App\Models\Patient;
use App\Models\User;
use App\Support\Phone;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Validator;
use Livewire\Volt\Volt;
use Tests\TestCase;

class PhoneFormatTest extends TestCase
{
    use RefreshDatabase;

    private const MESSAGE = 'debe tener exactamente 11 números, sin espacios ni signos (ej. 04141234567).';

    private function passes(?string $value, bool $required = false): bool
    {
        return Validator::make(['phone' => $value], ['phone' => Phone::rules($required)])->passes();
    }

    public function test_accepts_exactly_eleven_digits_including_leading_zero(): void
    {
        $this->assertTrue($this->passes('04141234567'));
        $this->assertTrue($this->passes('02125551234'));
        $this->assertTrue($this->passes('12345678901'));
    }

    public function test_rejects_wrong_length_letters_spaces_and_signs(): void
    {
        foreach (['0414123456', '041412345678', '0414-1234567', '0414 1234567', '+5841412345', '0414123456a', '(0414)12345', '٠٤١٤١٢٣٤٥٦٧'] as $bad) {
            $this->assertFalse($this->passes($bad), "Debió rechazar: $bad");
        }
    }

    public function test_empty_is_allowed_unless_required(): void
    {
        $this->assertTrue($this->passes(null));
        $this->assertTrue($this->passes(''));
        $this->assertFalse($this->passes(null, true));
    }

    public function test_doctor_profile_validates_both_phones(): void
    {
        $doctor = User::factory()->create(['role' => 'doctor']);

        Volt::actingAs($doctor)
            ->test('medical-doctors.profile')
            ->set('phone', '0414-123-4567')
            ->set('secondary_phone', '0424123')
            ->call('save')
            ->assertHasErrors(['phone' => 'regex', 'secondary_phone' => 'regex'])
            ->assertSee('El teléfono principal ' . self::MESSAGE)
            ->assertSee('El teléfono secundario ' . self::MESSAGE)
            ->set('phone', '04141234567')
            ->set('secondary_phone', '04241234567')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame('04141234567', $doctor->fresh()->phone);
        $this->assertSame('04241234567', $doctor->doctorProfile()->value('secondary_phone'));
    }

    public function test_user_form_validates_phone_and_keeps_leading_zero(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $form = fn ($phone) => Volt::actingAs($admin)->test('users.index')
            ->call('openModal')
            ->set('name', 'Ana Recepción')
            ->set('email', 'ana@example.com')
            ->set('password', 'secreto123')
            ->set('staffCategory', 'collaborator')->set('staffPosition', 'Secretaria')
            ->set('phone', $phone)
            ->call('save');

        $form('4141234567')->assertHasErrors(['phone' => 'regex'])->assertSee('El teléfono ' . self::MESSAGE);
        $this->assertNull(User::where('email', 'ana@example.com')->first());

        $form('04141234567')->assertHasNoErrors();
        $this->assertSame('04141234567', User::where('email', 'ana@example.com')->value('phone'));
    }

    public function test_patient_form_validates_phone(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $form = fn ($phone) => Volt::actingAs($admin)->test('patients.index')
            ->call('openModal')
            ->set('first_names', 'Pedro')
            ->set('last_names', 'Pérez')
            ->set('birth_date', '1990-01-01')
            ->set('dni', 'V-99999')
            ->set('phone', $phone)
            ->call('save');

        $form('0414.123.45')->assertHasErrors(['phone' => 'regex']);
        $this->assertSame(0, Patient::count());

        $form('')->assertHasNoErrors();
        $this->assertNull(Patient::sole()->phone);
    }

    public function test_phone_input_only_offers_numeric_entry(): void
    {
        $html = (string) $this->blade('<x-phone-input id="t" wire:model="phone" />');

        $this->assertStringContainsString('inputmode="numeric"', $html);
        $this->assertStringContainsString('pattern="[0-9]{11}"', $html);
        $this->assertStringContainsString("replace(/\\D/g, '').slice(0, 11)", $html);
        $this->assertStringContainsString('wire:model="phone"', $html);
    }
}
