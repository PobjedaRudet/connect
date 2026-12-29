<?php

namespace Tests\Feature;

use App\Mail\ThirdPartyEmergencyRequestMail;
use App\Models\ThirdParty;
use App\Models\ThirdPartyEmergencyRequest;
use App\Models\ThirdPartyVisit;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\CreatesTrecaLicaSchema;
use Tests\TestCase;

/**
 * Modul Evidencija trećih lica — faza 3 (hitni ulaz).
 */
class TrecaLicaHitniTest extends TestCase
{
    use CreatesTrecaLicaSchema;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->createTrecaLicaSchema();
        Carbon::setTestNow('2026-12-10 09:00:00');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        $this->dropTrecaLicaSchema();
        parent::tearDown();
    }

    public function test_gate_creates_request_and_mail_goes_to_sef_ppz_and_ppz(): void
    {
        Mail::fake();
        $sef = $this->user('Šef PPZ', 'sef.ppz@example.test');
        $ppz = $this->user('PPZ', 'ppz@example.test');
        $this->user('HR', 'hr@example.test');
        $gate = $this->user('Kapija', 'kapija@example.test');

        $this->actingAs($gate)
            ->post(route('treca-lica.hitni.store'), [
                'first_name' => 'Edin',
                'last_name' => 'Mujić',
                'company_name' => 'Hitna servis d.o.o.',
                'id_card_number' => ' 1e 999 ',
                'vehicle_registration' => 'a12-k-345',
                'reason' => 'Kvar na trafostanici.',
            ])
            ->assertRedirect(route('treca-lica.kapija'))
            ->assertSessionHasNoErrors();

        $req = ThirdPartyEmergencyRequest::query()->sole();
        $this->assertSame('pending', $req->status);
        $this->assertSame('1E999', $req->id_card_number);
        $this->assertSame('A12-K-345', $req->vehicle_registration);
        $this->assertSame($gate->id, (int) $req->requested_by);

        // Lice se ne upisuje u registar.
        $this->assertSame(0, ThirdParty::query()->withTrashed()->count());

        Mail::assertSent(ThirdPartyEmergencyRequestMail::class, function (ThirdPartyEmergencyRequestMail $mail) use ($sef, $ppz, $req) {
            return $mail->hasTo($sef->email)
                && $mail->hasTo($ppz->email)
                && !$mail->hasTo('hr@example.test')
                && !$mail->hasTo('kapija@example.test')
                && $mail->emergencyRequest->is($req)
                && str_contains($mail->approveUrl, 'signature=')
                && str_contains($mail->rejectUrl, 'signature=');
        });
    }

    public function test_signed_link_approves_request(): void
    {
        $req = $this->pendingRequest();
        $sef = $this->user('Šef PPZ');
        $mail = new ThirdPartyEmergencyRequestMail($req);

        $this->actingAs($sef)->get($mail->approveUrl)
            ->assertOk()
            ->assertSee('Hitni ulaz odobren');

        $req->refresh();
        $this->assertSame('approved', $req->status);
        $this->assertSame($sef->id, (int) $req->decided_by);
        $this->assertTrue($req->decided_at->equalTo(Carbon::now()));

        // Drugi klik (npr. Odbij od kolege) ne mijenja odluku.
        $this->actingAs($this->user('PPZ'))->get($mail->rejectUrl)
            ->assertOk()
            ->assertSee('već riješen');
        $this->assertSame('approved', $req->fresh()->status);
    }

    public function test_signed_link_rejects_request(): void
    {
        $req = $this->pendingRequest();
        $mail = new ThirdPartyEmergencyRequestMail($req);

        $this->actingAs($this->user('PPZ'))->get($mail->rejectUrl)
            ->assertOk()
            ->assertSee('Hitni ulaz odbijen');

        $this->assertSame('rejected', $req->fresh()->status);
    }

    public function test_unsigned_tampered_and_expired_links_are_rejected(): void
    {
        $req = $this->pendingRequest();
        $sef = $this->user('Šef PPZ');

        // Bez potpisa.
        $this->actingAs($sef)
            ->get(route('treca-lica.hitni.email', ['emergencyRequest' => $req->id, 'decision' => 'odobri']))
            ->assertForbidden();

        // Potpis od linka Odbij, a odluka promijenjena u Odobri.
        $mail = new ThirdPartyEmergencyRequestMail($req);
        $tampered = str_replace('/email/odbij', '/email/odobri', $mail->rejectUrl);
        $this->actingAs($sef)->get($tampered)->assertForbidden();

        // Istekao link (važi 12 sati).
        $this->travel(ThirdPartyEmergencyRequest::LINK_VALID_HOURS)->hours();
        $this->travel(1)->minutes();
        $this->actingAs($sef)->get($mail->approveUrl)
            ->assertForbidden()
            ->assertSee('nevažeći ili je istekao');

        $this->assertSame('pending', $req->fresh()->status);
    }

    public function test_signed_link_requires_login_and_ppz_function(): void
    {
        $req = $this->pendingRequest();
        $mail = new ThirdPartyEmergencyRequestMail($req);

        // Neprijavljen: na prijavu (nakon prijave vraća na isti link).
        $this->get($mail->approveUrl)->assertRedirect(route('login'));

        // Prijavljen, ali bez prava (Kapija, HR).
        $this->actingAs($this->user('Kapija'))->get($mail->approveUrl)->assertForbidden();
        $this->actingAs($this->user('HR'))->get($mail->approveUrl)->assertForbidden();

        $this->assertSame('pending', $req->fresh()->status);

        // Admin smije.
        $admin = User::factory()->create(['funkcija' => null, 'isadmin' => true]);
        $this->actingAs($admin)->get($mail->approveUrl)->assertOk();
        $this->assertSame('approved', $req->fresh()->status);
    }

    public function test_rejected_or_pending_request_does_not_allow_entry(): void
    {
        $gate = $this->user('Kapija');

        $pending = $this->pendingRequest();
        $this->actingAs($gate)->post(route('treca-lica.hitni.ulaz', $pending))
            ->assertSessionHasErrors(['emergency' => 'Ulaz nije dozvoljen: zahtjev još čeka odobrenje službe ZNR i PPZ.']);

        $rejected = $this->pendingRequest(['id_card_number' => '2B222']);
        $this->actingAs($this->user('PPZ'))
            ->post(route('treca-lica.hitni.odluka', $rejected), ['decision' => 'reject', 'decision_note' => 'Nije hitno, neka dođu s najavom.'])
            ->assertSessionHasNoErrors();
        $this->assertSame('Nije hitno, neka dođu s najavom.', $rejected->fresh()->decision_note);

        $this->actingAs($gate)->post(route('treca-lica.hitni.ulaz', $rejected))
            ->assertSessionHasErrors(['emergency' => 'Ulaz nije dozvoljen: služba ZNR i PPZ je odbila hitni ulaz.']);

        $this->assertSame(0, ThirdPartyVisit::query()->count());
    }

    public function test_approved_request_creates_one_day_emergency_visit_without_registry_person(): void
    {
        $gate = $this->user('Kapija');
        $req = $this->pendingRequest();
        $this->actingAs($this->user('Šef PPZ'))
            ->post(route('treca-lica.hitni.odluka', $req), ['decision' => 'approve'])
            ->assertSessionHasNoErrors();

        // Kapija vidi odobrenje (polling na Kapija ekranu).
        $this->actingAs($gate)->get(route('treca-lica.kapija'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('TrecaLica/Kapija')
                ->has('emergency_requests', 1)
                ->where('emergency_requests.0.status', 'approved')
                ->where('emergency_requests.0.can_enter', true));

        Carbon::setTestNow('2026-12-10 10:15:00');
        $this->actingAs($gate)->post(route('treca-lica.hitni.ulaz', $req))->assertSessionHasNoErrors();

        $visit = ThirdPartyVisit::query()->sole();
        $this->assertSame(ThirdPartyVisit::TYPE_EMERGENCY, $visit->type);
        $this->assertNull($visit->third_party_id);
        $this->assertSame($req->id, (int) $visit->emergency_request_id);
        $this->assertSame($visit->id, (int) $req->fresh()->visit_id);
        $this->assertSame(0, ThirdParty::query()->withTrashed()->count());

        // Odobrenje važi za jedan ulaz.
        $this->actingAs($gate)->post(route('treca-lica.hitni.ulaz', $req))->assertSessionHasErrors('emergency');
        $this->assertSame(1, ThirdPartyVisit::query()->count());

        // Vidljivo na listi za evakuaciju, jasno označeno.
        $this->actingAs($this->user('HR'))->get(route('treca-lica.u-krugu'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('TrecaLica/UKrugu')
                ->has('visits', 1)
                ->where('visits.0.type', 'emergency')
                ->where('visits.0.full_name', 'Mujić Edin')
                ->where('visits.0.id_card_number', '1E999')
                ->where('visits.0.company', 'Hitna servis d.o.o.')
                ->where('visits.0.person_id', null)
                ->where('visits.0.overstayed', false));

        // Izlaz radi kao i za redovne posjete.
        $this->actingAs($gate)->post(route('treca-lica.posjete.izlaz', $visit))
            ->assertSessionHas('success', 'Upisan izlaz: Mujić Edin.');
        $this->assertNotNull($visit->fresh()->exited_at);
    }

    public function test_approval_is_valid_only_on_the_day_of_approval(): void
    {
        $req = $this->pendingRequest();
        $this->actingAs($this->user('PPZ'))->post(route('treca-lica.hitni.odluka', $req), ['decision' => 'approve']);

        Carbon::setTestNow('2026-12-11 07:00:00');

        $this->actingAs($this->user('Kapija'))->post(route('treca-lica.hitni.ulaz', $req))
            ->assertSessionHasErrors(['emergency' => 'Odobrenje je važilo samo 10.12.2026. Za ulaz treba novi zahtjev.']);
        $this->assertSame(0, ThirdPartyVisit::query()->count());
    }

    public function test_emergency_visit_left_open_after_the_day_is_flagged(): void
    {
        $req = $this->pendingRequest();
        $this->actingAs($this->user('PPZ'))->post(route('treca-lica.hitni.odluka', $req), ['decision' => 'approve']);
        $this->actingAs($this->user('Kapija'))->post(route('treca-lica.hitni.ulaz', $req))->assertSessionHasNoErrors();

        Carbon::setTestNow('2026-12-11 08:00:00');

        $this->actingAs($this->user('PPZ'))->get(route('treca-lica.u-krugu'))
            ->assertInertia(fn (Assert $page) => $page->where('visits.0.overstayed', true));
    }

    public function test_hitni_screen_access_and_validation(): void
    {
        $req = $this->pendingRequest();
        $this->pendingRequest(['id_card_number' => '3C333', 'status' => 'rejected', 'decided_at' => Carbon::now()]);

        $this->actingAs($this->user('PPZ'))->get(route('treca-lica.hitni.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('TrecaLica/Hitni')
                ->has('pending', 1)
                ->where('pending.0.id', $req->id)
                ->has('history.data', 1));

        $gate = $this->user('Kapija');
        $this->actingAs($gate)->get(route('treca-lica.hitni.index'))->assertForbidden();
        $this->actingAs($gate)->post(route('treca-lica.hitni.odluka', $req), ['decision' => 'approve'])->assertForbidden();

        // Zahtjev može poslati samo Kapija / ZNR i PPZ.
        $this->actingAs($this->user('HR'))->post(route('treca-lica.hitni.store'), [])->assertForbidden();

        // Obavezna polja i dupli zahtjev za isto lice.
        $this->actingAs($gate)->post(route('treca-lica.hitni.store'), [])
            ->assertSessionHasErrors(['first_name', 'last_name', 'company_name', 'id_card_number', 'reason']);

        $this->actingAs($gate)->post(route('treca-lica.hitni.store'), [
            'first_name' => 'Edin', 'last_name' => 'Mujić', 'company_name' => 'X', 'id_card_number' => '1e999', 'reason' => 'Opet',
        ])->assertSessionHasErrors(['id_card_number' => 'Za ovo lice već postoji zahtjev koji čeka odobrenje.']);
    }

    public function test_dashboard_json_flow_request_entry_and_exit(): void
    {
        \Illuminate\Support\Facades\Mail::fake();
        $gate = $this->user('Kapija');

        // Zahtjev s /kapija (axios, JSON).
        $this->actingAs($gate)->postJson(route('treca-lica.hitni.store'), [])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['first_name', 'last_name', 'id_card_number', 'reason']);

        $this->actingAs($gate)->postJson(route('treca-lica.hitni.store'), [
            'first_name' => 'Edin', 'last_name' => 'Mujić', 'company_name' => 'Hitna servis d.o.o.',
            'id_card_number' => '1e999', 'reason' => 'Kvar na trafostanici.',
        ])->assertCreated()->assertJsonStructure(['message', 'id']);

        $req = ThirdPartyEmergencyRequest::query()->sole();

        // Dok čeka odobrenje, ulaz se odbija s porukom.
        $this->actingAs($gate)->postJson(route('treca-lica.hitni.ulaz', $req))
            ->assertStatus(422)->assertJsonValidationErrors('emergency');

        $this->actingAs($this->user('PPZ'))
            ->post(route('treca-lica.hitni.odluka', $req), ['decision' => 'approve'])
            ->assertSessionHasNoErrors();

        $this->actingAs($gate)->postJson(route('treca-lica.hitni.ulaz', $req))
            ->assertOk()->assertJsonPath('message', 'Upisan hitni ulaz: '.$req->full_name.'.');

        $visit = ThirdPartyVisit::query()->sole();
        $this->actingAs($gate)->postJson(route('treca-lica.posjete.izlaz', $visit))->assertOk();
        $this->assertNotNull($visit->fresh()->exited_at);

        $this->actingAs($gate)->postJson(route('treca-lica.posjete.izlaz', $visit))
            ->assertStatus(422)->assertJsonValidationErrors('exit');

        // HR i IT ne mogu poslati zahtjev ni kad ga pozovu direktno.
        foreach (['HR', 'IT'] as $funkcija) {
            $this->actingAs($this->user($funkcija))->postJson(route('treca-lica.hitni.store'), [])->assertForbidden();
        }
    }

    private function user(string $funkcija, ?string $email = null): User
    {
        return User::factory()->create(array_filter([
            'funkcija' => $funkcija,
            'isadmin' => false,
            'email' => $email,
        ], fn ($v) => $v !== null));
    }

    private function pendingRequest(array $overrides = []): ThirdPartyEmergencyRequest
    {
        return ThirdPartyEmergencyRequest::query()->create(array_merge([
            'first_name' => 'Edin',
            'last_name' => 'Mujić',
            'company_name' => 'Hitna servis d.o.o.',
            'id_card_number' => '1E999',
            'vehicle_registration' => null,
            'reason' => 'Kvar na trafostanici.',
            'status' => 'pending',
        ], $overrides));
    }
}
