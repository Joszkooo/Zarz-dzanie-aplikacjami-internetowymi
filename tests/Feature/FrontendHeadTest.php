<?php

namespace Tests\Feature;

use Tests\TestCase;

class FrontendHeadTest extends TestCase
{
    protected function menuHtml(): string
    {
        $response = $this->get('/food-hall/menus');
        $response->assertOk();

        return $response->getContent();
    }

    public function test_no_render_blocking_resources_from_other_servers(): void
    {
        $html = $this->menuHtml();

        $this->assertStringNotContainsString('cdnjs.cloudflare.com', $html);
        $this->assertStringNotContainsString('unpkg.com/leaflet', $html);
        $this->assertStringContainsString('/fonts/fontawesome/css/all.min.css', $html);
    }

    public function test_viewport_allows_zoom_and_page_has_description(): void
    {
        $html = $this->menuHtml();

        $this->assertStringNotContainsString('user-scalable=no', $html);
        $this->assertStringNotContainsString('maximum-scale=1', $html);
        $this->assertMatchesRegularExpression('/<meta name="description" content="[^"]+">/', $html);
    }

    public function test_every_dish_button_has_accessible_name_and_dish_heading_is_h4(): void
    {
        $html = $this->menuHtml();
        $dishes = substr_count($html, '<h4 class="menu-name');
        $named = substr_count($html, 'aria-label="Dodaj do koszyka: ') + substr_count($html, 'aria-label="Niedostępne teraz: ');

        $this->assertGreaterThan(0, $dishes);
        $this->assertSame($dishes, $named);
        $this->assertStringNotContainsString('<h6 class="menu-name', $html);
    }

    public function test_cookie_banner_uses_button_instead_of_javascript_link(): void
    {
        $html = $this->menuHtml();

        $this->assertStringNotContainsString('javascript:void(0)', $html);
        $this->assertMatchesRegularExpression('/<button[^>]*id="eu-cookie-action"/', $html);
    }
}
