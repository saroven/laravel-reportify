<?php

use Saroven\Reportify\Support\ExportOptions;

it('creates ExportOptions from array with sensible defaults', function () {
    $options = ExportOptions::fromArray([]);

    expect($options->filename)->toBeNull()
        ->and($options->paperSize)->toBe('A4')
        ->and($options->orientation)->toBe('P')
        ->and($options->hidePdfHeader)->toBeFalse()
        ->and($options->separator)->toBe(' | ')
        ->and($options->extension)->toBe('txt');
});

it('maps known keys and preserves extra custom keys', function () {
    $options = ExportOptions::fromArray([
        'filename'      => 'custom-name',
        'paper_size'    => 'A3',
        'orientation'   => 'L',
        'headerMargin'  => 0,
        'hidePageNumber' => true,
        'customKey'     => 'customValue',
    ]);

    expect($options->filename)->toBe('custom-name')
        ->and($options->paperSize)->toBe('A3')
        ->and($options->orientation)->toBe('L')
        ->and($options->headerMargin)->toBe(0)
        ->and($options->hidePageNumber)->toBeTrue()
        ->and($options->extra)->toBe(['customKey' => 'customValue']);

    $array = $options->toArray();
    expect($array['filename'])->toBe('custom-name')
        ->and($array['headerMargin'])->toBe(0)
        ->and($array['customKey'])->toBe('customValue');
});

it('creates an immutable copy when merging overrides', function () {
    $original = ExportOptions::fromArray(['filename' => 'base', 'hidePdfFooter' => false]);
    $merged = $original->merge(['hidePdfFooter' => true, 'firstLoop' => true]);

    expect($original->hidePdfFooter)->toBeFalse()
        ->and($original->extra)->not->toHaveKey('firstLoop')
        ->and($merged->hidePdfFooter)->toBeTrue()
        ->and($merged->filename)->toBe('base')
        ->and($merged->extra['firstLoop'])->toBeTrue();
});
