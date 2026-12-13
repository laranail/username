<?php

declare(strict_types=1);

use Simtabi\Laranail\Username\Support\Violation;
use Simtabi\Laranail\Username\Policies\LengthPolicy;
use Simtabi\Laranail\Username\Policies\PatternPolicy;
use Simtabi\Laranail\Username\Policies\CharactersPolicy;
use Simtabi\Laranail\Username\Policies\BlockedTermsPolicy;
use Simtabi\Laranail\Username\Policies\ReservedWordsPolicy;

/**
 * @param list<Violation> $violations
 *
 * @return list<string>
 */
function codes(array $violations): array
{
    return array_values(array_map(static fn (Violation $violation): string => $violation->code, $violations));
}

it('checks length at both ends and counts characters, not bytes', function (): void {
    $policy = new LengthPolicy(3, 6);

    expect($policy->check('ab'))->toEqual([new Violation('length_min', ['min' => 3])])
        ->and($policy->check('abcdefg'))->toEqual([new Violation('length_max', ['max' => 6])])
        ->and($policy->check('abc'))->toBe([])
        ->and($policy->check('éééééé'))->toBe([]);
});

it('refuses an unusable length range when it is built', function (): void {
    expect(fn () => new LengthPolicy(5, 3))->toThrow(InvalidArgumentException::class)
        ->and(fn () => new LengthPolicy(0, 3))->toThrow(InvalidArgumentException::class);
});

it('allows letters, digits and the configured separators only', function (): void {
    $policy = new CharactersPolicy('._');

    expect($policy->check('ama.k_2'))->toBe([])
        ->and(codes($policy->check('ama k')))->toBe(['invalid_characters'])
        ->and(codes($policy->check('ama-k')))->toBe(['invalid_characters'])
        ->and(codes($policy->check('ámá')))->toContain('invalid_characters');
});

it('refuses separators at the ends and in a row', function (): void {
    $policy = new CharactersPolicy('._-');

    expect(codes($policy->check('.ama')))->toBe(['starts_with_separator'])
        ->and(codes($policy->check('ama_')))->toBe(['ends_with_separator'])
        ->and(codes($policy->check('a..b')))->toBe(['consecutive_separators']);
});

it('requires a leading letter and refuses all-digit handles unless allowed', function (): void {
    expect(codes((new CharactersPolicy)->check('9lives')))->toBe(['must_start_with_letter'])
        ->and(codes((new CharactersPolicy)->check('12345')))->toContain('numeric_only')
        ->and((new CharactersPolicy(startWithLetter: false, allowNumericOnly: true))->check('12345'))->toBe([]);
});

it('accepts letters from any script only when unicode is on', function (): void {
    expect((new CharactersPolicy(unicode: true))->check('ámá'))->toBe([])
        ->and(codes((new CharactersPolicy(unicode: true))->check('ama!')))->toBe(['invalid_characters']);
});

it('matches reserved words whole and ignores case and separators', function (): void {
    $policy = new ReservedWordsPolicy(['admin', 'Sup.port']);

    expect(codes($policy->check('ADMIN')))->toBe(['reserved_word'])
        ->and(codes($policy->check('ad.min')))->toBe(['reserved_word'])
        ->and(codes($policy->check('support')))->toBe(['reserved_word'])
        ->and($policy->check('administrator'))->toBe([])
        ->and($policy->check('kofi'))->toBe([]);
});

it('never names the matched reserved word or blocked term in a violation', function (): void {
    $reserved = (new ReservedWordsPolicy(['hunter']))->check('hunter');
    $blocked = (new BlockedTermsPolicy(['badword']))->check('xbadwordx');

    expect(json_encode([$reserved, $blocked]))->not->toContain('hunter')->not->toContain('badword');
});

it('blocks a term anywhere in the handle, even split by separators', function (): void {
    $policy = new BlockedTermsPolicy(['bad']);

    expect(codes($policy->check('sobadly')))->toBe(['blocked_term'])
        ->and(codes($policy->check('b.a.d')))->toBe(['blocked_term'])
        ->and($policy->check('good'))->toBe([]);
});

it('refuses a pattern match and a pattern that does not compile', function (): void {
    $policy = new PatternPolicy(['/^user\d+$/']);

    expect(codes($policy->check('user123')))->toBe(['forbidden_pattern'])
        ->and($policy->check('users'))->toBe([])
        ->and(fn () => new PatternPolicy(['/(unclosed']))->toThrow(InvalidArgumentException::class);
});
