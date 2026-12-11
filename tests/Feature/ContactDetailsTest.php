<?php

namespace Tests\Feature;

use Tests\TestCase;

/**
 * The contact section's phone and location must match the Google/Bing/Clutch listings
 * (owner's decision, 2026-12-11). Checks the Vue source and the committed build the live
 * site serves, so a forgotten `npm run build` fails too.
 */
class ContactDetailsTest extends TestCase
{
    private const PHONE = '+40 723 579 274';

    private const LOCATION = 'Cluj-Napoca, RO';

    private const OLD = ['Bucharest', 'Bucureşti', 'București', '(248) 387', '2483879399', '387-9399'];

    private function assertContactFacts(string $text, string $where): void
    {
        $this->assertStringContainsString(self::PHONE, $text, "$where: phone");
        $this->assertStringContainsString(self::LOCATION, $text, "$where: location");
        $this->assertStringContainsString('Phone (SMS)', $text, "$where: phone label");
        foreach (self::OLD as $old) {
            $this->assertStringNotContainsString($old, $text, "$where still has \"$old\"");
        }
    }

    public function test_contact_section_source_has_the_current_phone_and_location(): void
    {
        $this->assertContactFacts(
            file_get_contents(resource_path('js/Components/ContactSection.vue')),
            'ContactSection.vue'
        );
    }

    public function test_committed_build_has_the_current_phone_and_location(): void
    {
        $manifest = json_decode(file_get_contents(public_path('build/manifest.json')), true);
        $files = collect($manifest)->pluck('file')
            ->filter(fn ($file) => preg_match('#^assets/ContactSection-[^/]+\.js$#', $file))
            ->unique()->values();

        $this->assertCount(1, $files, 'the build manifest must have one ContactSection chunk');
        $this->assertContactFacts(file_get_contents(public_path('build/'.$files[0])), $files[0]);
    }

    public function test_no_built_asset_still_has_the_old_details(): void
    {
        foreach (glob(public_path('build/assets/*.js')) as $file) {
            $text = file_get_contents($file);
            foreach (self::OLD as $old) {
                $this->assertStringNotContainsString($old, $text, basename($file)." still has \"$old\"");
            }
        }
    }
}
