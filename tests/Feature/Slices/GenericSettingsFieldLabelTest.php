<?php

namespace LaraSlice\Tests\Feature\Slices;

use LaraSlice\Tests\TestCase;

class GenericSettingsFieldLabelTest extends TestCase
{
    public function test_canonical_settings_scalar_controls_have_bound_labels(): void
    {
        $this->actingAs($this->makeSuperAdmin());
        // These fields come from the upstream slice manifests, not a host
        // fixture or invented Content/CMS module.
        $sections = [
            'FileMedia:media' => ['quota_files', 'thumb_px'],
            'Webhooks:webhooks' => ['backoff_first_seconds', 'backoff_second_seconds', 'backoff_third_seconds'],
            'Users:users' => ['purge_min_anonymised_days'],
        ];
        foreach ($sections as $section => $handles) {
            $html = $this->get(route('settings.hub', ['section' => $section]))->assertOk()->getContent();
            $document = new \DOMDocument();
            $document->loadHTML('<?xml encoding="UTF-8">'.$html, LIBXML_NOERROR | LIBXML_NOWARNING);
            $xpath = new \DOMXPath($document);
            foreach ($handles as $handle) {
                $id = 'fld-'.$handle;
                $this->assertSame(1, $xpath->query('//*[@id="'.$id.'"]')->length, $section.':'.$handle);
                $control = $xpath->query('//input[@id="'.$id.'" and @name="'.$handle.'" and @type="number"]');
                $this->assertSame(1, $control->length, $handle);
                $label = $xpath->query('//label[@for="'.$id.'"]');
                $this->assertSame(1, $label->length, $handle);
                $this->assertNotSame('', trim($label->item(0)->textContent), $handle);
            }
        }
    }
}
