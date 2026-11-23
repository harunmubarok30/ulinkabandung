<?php

namespace Tests\Unit;

use App\Http\Requests\ReportPlaceRequest;
use App\Http\Requests\ReportReviewRequest;
use App\Http\Requests\StorePlaceSubmissionRequest;
use App\Http\Requests\StoreReviewRequest;
use App\Http\Requests\UpdatePlaceInfoRequest;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Tests\TestCase;

class RequestValidationTest extends TestCase
{
    use RefreshDatabase;

    /** Baris minimal yang valid menurut skema asli (id eksplisit; dibatalkan otomatis di akhir tiap tes). */
    protected function setUp(): void
    {
        parent::setUp();

        DB::table('categories')->insert(['id' => 1, 'code' => 'cafe', 'name' => 'Cafe']);
        DB::table('facilities')->insertOrIgnore(['code' => 'wifi', 'name' => 'Wi-Fi', 'group' => 'UMUM']); // migrasi colokan sudah mengisi id 1
        DB::statement(<<<'SQL'
            INSERT INTO districts (id, bps_code, name, center, boundary) VALUES (
                1, '3273230', 'Coblong',
                ST_GeogFromText('POINT(107.61 -6.89)'),
                ST_GeogFromText('MULTIPOLYGON(((107.60 -6.90, 107.62 -6.90, 107.62 -6.88, 107.60 -6.88, 107.60 -6.90)))')
            )
            SQL);
        DB::statement(<<<'SQL'
            INSERT INTO places (id, slug, name, category_id, district_id, location)
            VALUES (1, 'kopi-uji', 'Kopi Uji', 1, 1, ST_GeogFromText('POINT(107.61 -6.89)'))
            SQL);
    }

    /** @param array<string, mixed> $data */
    private function passes(FormRequest $request, array $data): bool
    {
        $request->merge($data);

        return Validator::make($data, $request->rules())->passes();
    }

    public function test_valid_review_passes(): void
    {
        $this->assertTrue($this->passes(new StoreReviewRequest, [
            'rating' => 5,
            'body' => 'Tempatnya nyaman buat nugas seharian penuh.',
            'suitability' => ['NUGAS', 'PASANGAN'],
            'photo_tokens' => [Str::random(40)],
            'submission_key' => (string) Str::uuid(),
        ]));
    }

    public function test_rating_only_review_is_valid(): void
    {
        $this->assertTrue($this->passes(new StoreReviewRequest, ['rating' => 3, 'submission_key' => (string) Str::uuid()]));
    }

    public function test_review_rejects_bad_rating_and_short_body(): void
    {
        $this->assertFalse($this->passes(new StoreReviewRequest, [
            'rating' => 6,
            'body' => 'Terlalu pendek',
            'submission_key' => (string) Str::uuid(),
        ]));
    }

    public function test_review_rejects_more_than_four_chips(): void
    {
        $this->assertFalse($this->passes(new StoreReviewRequest, [
            'rating' => 4,
            'suitability' => ['KELUARGA', 'NUGAS', 'ROMBONGAN', 'PASANGAN', 'LAIN'],
            'submission_key' => (string) Str::uuid(),
        ]));
    }

    public function test_review_rejects_duplicate_chips_and_more_than_five_photos(): void
    {
        $this->assertFalse($this->passes(new StoreReviewRequest, [
            'rating' => 4, 'suitability' => ['NUGAS', 'NUGAS'], 'submission_key' => (string) Str::uuid(),
        ]));
        $this->assertFalse($this->passes(new StoreReviewRequest, [
            'rating' => 4, 'photo_tokens' => array_map(fn () => Str::random(40), range(1, 6)), 'submission_key' => (string) Str::uuid(),
        ]));
    }

    public function test_review_report_note_required_only_for_other(): void
    {
        $this->assertTrue($this->passes(new ReportReviewRequest, ['reason' => 'SPAM']));
        $this->assertFalse($this->passes(new ReportReviewRequest, ['reason' => 'OTHER']));
        $this->assertTrue($this->passes(new ReportReviewRequest, [
            'reason' => 'OTHER',
            'note' => 'Alasannya tidak ada di pilihan.',
        ]));
    }

    public function test_place_report_note_required_for_wrong_info_and_other(): void
    {
        $this->assertFalse($this->passes(new ReportPlaceRequest, ['kind' => 'WRONG_INFO']));
        $this->assertTrue($this->passes(new ReportPlaceRequest, ['kind' => 'CLOSED']));
        $this->assertTrue($this->passes(new ReportPlaceRequest, [
            'kind' => 'WRONG_INFO',
            'note' => 'Jam bukanya sudah berubah.',
        ]));
    }

    public function test_valid_submission_passes(): void
    {
        $this->assertTrue($this->passes(new StorePlaceSubmissionRequest, [
            'name' => 'Kopi Senja Coblong',
            'category_id' => 1,
            'lat' => -6.89,
            'lng' => 107.61,
            'address' => 'Jl. Dipati Ukur No. 12',
            'opening_hours' => [
                ['weekday' => 1, 'opens_at' => '08:00', 'closes_at' => '22:00'],
            ],
            'facility_codes' => ['wifi'],
            'submission_key' => (string) Str::uuid(),
        ]));
    }

    public function test_submission_rejects_short_name_and_bad_weekday(): void
    {
        $this->assertFalse($this->passes(new StorePlaceSubmissionRequest, [
            'name' => 'AB',
            'category_id' => 1,
            'lat' => -6.89,
            'lng' => 107.61,
            'submission_key' => (string) Str::uuid(),
        ]));
        $this->assertFalse($this->passes(new StorePlaceSubmissionRequest, [
            'name' => 'Kopi Senja',
            'category_id' => 1,
            'lat' => -6.89,
            'lng' => 107.61,
            'opening_hours' => [
                ['weekday' => 8, 'opens_at' => '08:00', 'closes_at' => '22:00'],
            ],
            'submission_key' => (string) Str::uuid(),
        ]));
    }

    public function test_submission_requires_evidence_when_owner(): void
    {
        $base = ['name' => 'Kopi Milik Saya', 'category_id' => 1, 'lat' => -6.89, 'lng' => 107.61, 'is_owner' => true, 'submission_key' => (string) Str::uuid()];

        $this->assertFalse($this->passes(new StorePlaceSubmissionRequest, $base));
        $this->assertTrue($this->passes(new StorePlaceSubmissionRequest, $base + [
            'evidence' => UploadedFile::fake()->create('bukti.jpg', 50, 'image/jpeg'),
        ]));
    }

    public function test_place_info_request_rules(): void
    {
        $base = ['name' => 'Kopi Bagus', 'category_id' => 1, 'lat' => -6.89, 'lng' => 107.61];

        $this->assertTrue($this->passes(new UpdatePlaceInfoRequest, $base + ['min_price' => 1000, 'max_price' => 2000]));
        $this->assertFalse($this->passes(new UpdatePlaceInfoRequest, $base + ['min_price' => 3000, 'max_price' => 2000]));
        $this->assertFalse($this->passes(new UpdatePlaceInfoRequest, $base + ['min_price' => 3000]));
        $this->assertTrue($this->passes(new UpdatePlaceInfoRequest, $base + ['opening_hours' => [['weekday' => 7, 'opens_at' => '00:00', 'closes_at' => '24:00']]]));
        $this->assertFalse($this->passes(new UpdatePlaceInfoRequest, $base + ['opening_hours' => [['weekday' => 7, 'opens_at' => '09:00', 'closes_at' => '09:00']]]));
    }
}
