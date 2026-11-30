<?php

it('renders reportify-buttons component blade template', function () {
    $view = $this->blade('<x-reportify-buttons />');

    $view->assertSee('Export')
        ->assertSee('aria-expanded="false"', false)
        ->assertDontSee('translate(0px, -40px)', false);
});

it('renders tailwind preset when ui_framework is configured as tailwind', function () {
    config(['reportify.ui_framework' => 'tailwind']);

    $view = $this->blade('<x-reportify-buttons />');

    $view->assertSee('Export In Other Format')
        ->assertSee('inline-flex');
});

it('renders reportify-scripts component blade template', function () {
    $view = $this->blade('<x-reportify-scripts />');

    $view->assertSee('exportLinkRedirectWithUrlParams');
});
