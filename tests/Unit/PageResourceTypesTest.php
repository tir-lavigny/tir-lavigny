<?php

namespace Tests\Unit;

use Illuminate\Support\Facades\File;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Finder\Finder;
use Tests\TestCase;

/**
 * Keeps the TypeScript types of the invoicing pages equal to what the server sends. Without it, a field
 * renamed on one side only would show as empty on the page.
 */
class PageResourceTypesTest extends TestCase
{
    private const RESOURCES = __DIR__.'/../../app/Http/Resources/BackOffice';

    private const TYPES = __DIR__.'/../../resources/js/types/invoicing.d.ts';

    #[DataProvider('resources')]
    public function test_a_resource_sends_the_fields_of_its_type(string $path, string $type): void
    {
        $resource = File::get($path);
        preg_match_all("/^ {12}'(\w+)' => (.*)$/m", $resource, $fields, PREG_SET_ORDER);
        $sent = [];

        foreach ($fields as [, $name, $value]) {
            $sent[$name] = str_contains($value, '$this->when') ? 'optional' : 'always';
        }

        $this->assertNotEmpty($sent, "No field was found in {$path}.");
        $this->assertSame($this->typeFields($type), $sent);
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function resources(): array
    {
        $resources = [];

        foreach (Finder::create()->files()->in(self::RESOURCES)->name('*Resource.php') as $file) {
            $path = $file->getPathname();
            $type = basename($path, 'Resource.php');

            if ($type !== 'Page') {
                $resources[$type] = [$path, $type];
            }
        }

        return $resources;
    }

    /**
     * @return array<string, string>
     */
    private function typeFields(string $type): array
    {
        $found = preg_match("/^export interface {$type} \{\n(.*?)^\}/ms", File::get(self::TYPES), $interface);
        $this->assertSame(1, $found, "The type {$type} is missing in invoicing.d.ts.");

        preg_match_all('/^ {4}(\w+)(\??):/m', $interface[1], $fields, PREG_SET_ORDER);

        return collect($fields)
            ->mapWithKeys(fn (array $field): array => [$field[1] => $field[2] === '?' ? 'optional' : 'always'])
            ->all();
    }
}
