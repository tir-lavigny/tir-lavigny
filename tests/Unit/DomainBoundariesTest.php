<?php

namespace Tests\Unit;

use Illuminate\Support\Facades\File;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Component\Finder\SplFileInfo;
use Tests\TestCase;

/**
 * Keeps the domains independent, so that one can change without touching the rest of the application.
 */
class DomainBoundariesTest extends TestCase
{
    private const INVOICING = 'App\Domains\Invoicing';

    private const MEMBERSHIP_FEES = 'App\Domains\MembershipFees';

    public function test_invoicing_does_not_know_about_membership_fees(): void
    {
        $this->assertNoReference(
            self::MEMBERSHIP_FEES,
            fn (string $path): bool => str_starts_with($path, 'Domains/Invoicing/')
                || preg_match('#^Http/\w+/BackOffice/Invoicing/#', $path) === 1,
        );
    }

    #[TestWith([self::INVOICING])]
    #[TestWith([self::MEMBERSHIP_FEES])]
    public function test_the_rest_of_the_application_does_not_know_about_the_domains(string $domain): void
    {
        $this->assertNoReference(
            $domain,
            fn (string $path): bool => ! str_starts_with($path, 'Domains/')
                && preg_match('#^Http/\w+/BackOffice/(Invoicing|MembershipFees)/#', $path) !== 1,
        );
    }

    public function test_the_domains_do_not_know_about_the_http_layer(): void
    {
        $this->assertNoReference('App\Http', fn (string $path): bool => str_starts_with($path, 'Domains/'));
    }

    /**
     * @param  callable(string): bool  $isChecked  Receives the path of a file, relative to the app folder.
     */
    private function assertNoReference(string $namespace, callable $isChecked): void
    {
        $checked = collect(File::allFiles(app_path()))
            ->filter(fn (SplFileInfo $file): bool => $isChecked($file->getRelativePathname()));
        $offenders = $checked
            ->filter(fn (SplFileInfo $file): bool => str_contains($file->getContents(), $namespace.'\\'))
            ->map(fn (SplFileInfo $file): string => $file->getRelativePathname())
            ->values()
            ->all();

        $this->assertNotEmpty($checked, 'No file was checked: a folder was probably renamed.');
        $this->assertSame([], $offenders, "These files must not use {$namespace}.");
    }
}
