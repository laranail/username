<?php

declare(strict_types=1);

namespace Simtabi\Laranail\Username\Styles;

/**
 * The bundled words for the `words` style. Short, neutral, ASCII and lowercase, and deliberately
 * free of anything an application might need to refuse; an application that wants its own lists
 * registers its own style.
 */
final class WordLists
{
    public const array ADJECTIVES = [
        'amber', 'bold', 'brave', 'bright', 'calm', 'clever', 'coral', 'crisp', 'eager', 'early',
        'fair', 'fleet', 'gentle', 'glad', 'golden', 'happy', 'honest', 'jolly', 'keen', 'kind',
        'lively', 'lucky', 'mellow', 'merry', 'mighty', 'noble', 'plucky', 'proud', 'quick', 'quiet',
        'rapid', 'ready', 'silver', 'smart', 'snowy', 'solar', 'steady', 'sunny', 'swift', 'tidy',
        'vivid', 'warm', 'wise', 'witty', 'zesty', 'lunar', 'misty', 'rustic', 'sleek', 'spry',
    ];

    public const array NOUNS = [
        'badger', 'beacon', 'birch', 'breeze', 'brook', 'canyon', 'cedar', 'comet', 'condor', 'crane',
        'dolphin', 'eagle', 'ember', 'falcon', 'fern', 'finch', 'fjord', 'fox', 'glacier', 'harbor',
        'heron', 'island', 'jaguar', 'lagoon', 'lark', 'lynx', 'maple', 'meadow', 'nebula', 'orbit',
        'otter', 'panda', 'pebble', 'pine', 'quartz', 'raven', 'reef', 'river', 'robin', 'sparrow',
        'summit', 'thistle', 'tiger', 'tundra', 'valley', 'willow', 'wolf', 'wren', 'yarrow', 'zephyr',
    ];
}
