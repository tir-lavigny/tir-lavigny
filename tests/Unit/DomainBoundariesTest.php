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

    private const CATALOG = 'App\Domains\Catalog';

    private const STOCK = 'App\Domains\Stock';

    private const REGISTER = 'App\Domains\Register';

    private const REGISTER_AND_STOCK_HTTP = '#^Http/(\w+/(API|BackOffice)/(Register|Stock)/|Resources/\w+\.php$)#';

    public function test_invoicing_does_not_know_about_membership_fees(): void
    {
        $this->assertNoReference(
            self::MEMBERSHIP_FEES,
            fn (string $path): bool => str_starts_with($path, 'Domains/Invoicing/')
                || preg_match('#^Http/\w+/BackOffice/Invoicing/#', $path) === 1,
        );
    }

    /** @param array<int, string> $exceptions */
    #[TestWith([self::STOCK, ['Domains/Catalog/Models/Product.php']])]
    #[TestWith([self::REGISTER, ['Domains/Catalog/Models/Product.php']])]
    public function test_the_catalog_does_not_know_about_stock_and_register(string $domain, array $exceptions): void
    {
        $this->assertNoReference($domain, fn (string $path): bool => str_starts_with($path, 'Domains/Catalog/'), $exceptions);
    }

    public function test_the_stock_does_not_know_about_the_register(): void
    {
        $this->assertNoReference(self::REGISTER, fn (string $path): bool => str_starts_with($path, 'Domains/Stock/'), [
            'Domains/Stock/Actions/CreateStockCount.php',
            'Domains/Stock/Actions/CreateStockTransfer.php',
            'Domains/Stock/Actions/RecordStockLoss.php',
            'Domains/Stock/Models/StockArchivedMovement.php',
            'Domains/Stock/Models/StockCount.php',
            'Domains/Stock/Models/StockLocation.php',
            'Domains/Stock/Models/StockMovement.php',
            'Domains/Stock/Models/StockTransfer.php',
            'Domains/Stock/Services/StockReportService.php',
            'Domains/Stock/Services/StockService.php',
        ]);
    }

    /** @param array<int, string> $exceptions */
    #[TestWith([self::CATALOG, []])]
    #[TestWith([self::STOCK, []])]
    #[TestWith([self::REGISTER, [
        'Actions/Member/DeleteMemberAction.php',
        'Actions/Member/DeleteUnusedMemberVouchersAction.php',
        'Actions/Member/OnboardMemberAction.php',
        'Http/Controllers/BackOffice/DashboardController.php',
        'Http/Controllers/BackOffice/MemberController.php',
        'Models/Member.php',
        'Services/MemberRegistrationPipelineService.php',
    ]])]
    public function test_the_rest_of_the_application_does_not_know_about_the_register(string $domain, array $exceptions): void
    {
        $this->assertNoReference(
            $domain,
            fn (string $path): bool => ! str_starts_with($path, 'Domains/') && preg_match(self::REGISTER_AND_STOCK_HTTP, $path) !== 1,
            $exceptions,
        );
    }

    #[TestWith([self::STOCK])]
    #[TestWith([self::REGISTER])]
    public function test_invoicing_does_not_know_about_stock_and_register(string $domain): void
    {
        $this->assertNoReference(
            $domain,
            fn (string $path): bool => preg_match('#(^Domains|/BackOffice)/(Invoicing|MembershipFees)/#', $path) === 1,
        );
    }

    #[TestWith([self::INVOICING])]
    #[TestWith([self::MEMBERSHIP_FEES])]
    public function test_the_register_domains_do_not_know_about_invoicing(string $domain): void
    {
        $this->assertNoReference(
            $domain,
            fn (string $path): bool => preg_match('#^Domains/(Catalog|Stock|Register)/#', $path) === 1,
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
     * @param  array<int, string>  $exceptions  Files that still break the rule. The list may only shrink.
     */
    private function assertNoReference(string $namespace, callable $isChecked, array $exceptions = []): void
    {
        $checked = collect(File::allFiles(app_path()))
            ->filter(fn (SplFileInfo $file): bool => $isChecked($file->getRelativePathname()));
        $offenders = $checked
            ->filter(fn (SplFileInfo $file): bool => str_contains($file->getContents(), $namespace.'\\'))
            ->map(fn (SplFileInfo $file): string => $file->getRelativePathname())
            ->sort()
            ->values()
            ->all();

        $this->assertNotEmpty($checked, 'No file was checked: a folder was probably renamed.');
        $this->assertSame($exceptions, $offenders, "These files must not use {$namespace}.");
    }
}
