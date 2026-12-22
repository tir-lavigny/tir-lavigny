<?php

namespace Tests\Unit\Services;

use App\Domains\MembershipFees\Exceptions\MembershipFeeException;
use App\Domains\MembershipFees\Models\MembershipFeeType;
use App\Domains\MembershipFees\Services\MembershipFeeResolver;
use App\MemberStatus;
use App\Models\Member;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MembershipFeeResolverTest extends TestCase
{
    use RefreshDatabase;

    public function test_resolves_the_fee_type_for_the_member_status(): void
    {
        $active = MembershipFeeType::factory()->create([
            'member_status' => MemberStatus::ACTIVE,
            'amount_cents' => 15000,
        ]);
        $passive = MembershipFeeType::factory()->passive()->create([
            'amount_cents' => 5000,
        ]);
        $resolver = app(MembershipFeeResolver::class);

        $this->assertSame($active->id, $resolver->resolve(Member::factory()->create())->id);
        $this->assertSame($passive->id, $resolver->resolve(Member::factory()->passive()->create())->id);
    }

    public function test_ignores_inactive_fee_types(): void
    {
        MembershipFeeType::factory()->inactive()->create(['amount_cents' => 12000]);
        $current = MembershipFeeType::factory()->create(['amount_cents' => 15000]);

        $this->assertSame($current->id, app(MembershipFeeResolver::class)->resolve(Member::factory()->create())->id);
    }

    public function test_rejects_a_member_status_whose_only_fee_type_is_inactive(): void
    {
        MembershipFeeType::factory()->inactive()->create();

        $this->expectExceptionObject(MembershipFeeException::feeTypeNotConfigured(MemberStatus::ACTIVE));

        app(MembershipFeeResolver::class)->assertStatusesConfigured([MemberStatus::ACTIVE]);
    }

    public function test_rejects_a_member_status_without_a_fee_type(): void
    {
        $this->expectException(MembershipFeeException::class);
        $this->expectExceptionMessage('Aucun type de cotisation actif n’est configuré');

        app(MembershipFeeResolver::class)->resolve(Member::factory()->create());
    }
}
