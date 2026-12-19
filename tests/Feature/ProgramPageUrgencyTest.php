<?php

namespace Tests\Feature;

use App\Models\PromoCode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Security\BuildsLmsFixtures;
use Tests\TestCase;

class ProgramPageUrgencyTest extends TestCase
{
    use RefreshDatabase;
    use BuildsLmsFixtures;

    public function test_batch_deadline_and_seats_come_from_the_course_and_disappear_at_the_deadline(): void
    {
        $this->freezeTime();
        $deadline = now()->addDay();
        $course = $this->makeCourse(null, ['next_batch_at' => $deadline, 'seats_left' => 7]);
        $url = route('courses.show', $course->slug);

        $this->get($url)->assertOk()
            ->assertSee('Batch berikutnya dimulai dalam')
            ->assertSee('data-countdown-until="'.$deadline->getTimestamp() * 1000 .'"', false)
            ->assertSee('Sisa <strong>7</strong> kursi', false);

        $this->travelTo($deadline);
        $this->get($url)->assertOk()->assertDontSee('data-countdown-until')->assertDontSee('data-seats-left');
    }

    public function test_empty_settings_are_hidden_and_seats_can_be_set_without_a_deadline(): void
    {
        $course = $this->makeCourse();
        $url = route('courses.show', $course->slug);
        $this->get($url)->assertOk()->assertDontSee('data-countdown-until')->assertDontSee('data-seats-left');

        $course->update(['seats_left' => 12]);
        $this->get($url)->assertOk()
            ->assertSee('Sisa <strong>12</strong> kursi', false)
            ->assertDontSee('data-countdown-until');
    }

    public function test_zero_seats_omits_the_seat_count_and_keeps_checkout_available(): void
    {
        $deadline = now()->addDay();
        $course = $this->makeCourse(null, ['price' => 299000, 'next_batch_at' => $deadline, 'seats_left' => 0]);
        $url = route('courses.show', $course->slug);
        $checkout = route('checkout.show', $course->slug);

        $this->get($url)->assertOk()
            ->assertSee('Batch berikutnya dimulai dalam')
            ->assertDontSee('data-seats-left')
            ->assertSee('href="'.$checkout.'"', false);

        $course->update(['next_batch_at' => null]);

        $this->get($url)->assertOk()
            ->assertDontSee('data-seats-left')
            ->assertDontSee('data-countdown-until')
            ->assertSee('href="'.$checkout.'"', false);
    }

    public function test_only_valid_promos_with_deadlines_show_a_countdown_including_an_applied_promo(): void
    {
        $this->freezeTime();
        $course = $this->makeCourse(null, ['price' => 299000]);
        $url = route('courses.show', $course->slug);
        $deadline = now()->addHours(4);

        foreach (['BATAS' => $deadline, 'LEWAT' => now()->subMinute(), 'TANPABATAS' => null] as $code => $end) {
            $promo = PromoCode::create([
                'code' => $code,
                'slug' => strtolower($code),
                'name' => $code,
                'value' => 10000,
                'is_active' => true,
                'end_date' => $end,
                'created_by' => $course->instructor_id,
            ]);
            $promo->courses()->attach($course);
        }

        $attribute = 'data-countdown-until="'.($deadline->getTimestamp() * 1000).'"';
        $this->get($url)->assertOk()->assertSee($attribute, false)->assertDontSee('LEWAT');
        $applied = $this->get($url.'?promo=BATAS')->assertOk()
            ->assertSee('Kode BATAS diterapkan')
            ->assertDontSee('data-copy="BATAS"', false);
        $this->assertSame(1, substr_count($applied->getContent(), $attribute));
        $this->travelTo($deadline->copy()->addSecond());
        $this->get($url.'?promo=BATAS')->assertOk()->assertDontSee('data-countdown-until');
    }
}
