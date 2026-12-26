<?php

return [
    'summary' => 'One phase built around Blood Power. Everything he and his beasts hit fills the bar; at full he puts a permanent Mark on a player. Keep the bar slow: kite the beasts, spread out, swap tanks.',
    'phases' => [
        [
            'name' => 'Fight',
            'trigger' => 'End of the intro scene',
            'abilities' => [
                [
                    'spell' => 72178, 'important' => true,
                    'text' => 'His abilities and his Blood Beasts generate Blood Power whenever they deal damage. Blood Power also makes him hit harder.',
                ],
                [
                    'spell' => 72293, 'roles' => ['healer'], 'important' => true,
                    'text' => 'Cast whenever Blood Power is full, on a player without a Mark. Permanent: every melee swing of the boss also hits each marked player. If a marked player dies, he heals himself.',
                ],
                [
                    'spell' => 72410, 'roles' => ['tank'], 'important' => true,
                    'text' => 'Debuff on the current tank for 20 s: his swings on that tank heal him and feed Blood Power. The other tank taunts as soon as it lands.',
                    'timer' => 'EVENT_RUNE_OF_BLOOD',
                ],
                [
                    'spell' => 72172, 'name' => 'Blood Beasts', 'roles' => ['ranged', 'tank'], 'important' => true,
                    'text' => 'Two beasts (five on 25-player). They resist area damage and every hit they land feeds Blood Power. Slow, stun and kill them at range; nobody lets them connect.',
                    'heroic' => '10 s after spawning the beasts get Scent of Blood: they hit harder and slow everyone near them. They must be dead or far away by then.',
                    'timer' => 'EVENT_SUMMON_BLOOD_BEAST',
                ],
                [
                    'spell' => 72378, 'roles' => ['ranged', 'healer'], 'important' => true,
                    'text' => 'Explodes on a random player and hits everyone near that player. It prefers targets at least 12 yd from the boss, so ranged players stand spread out at range.',
                    'timer' => 'EVENT_BLOOD_NOVA',
                ],
                [
                    'spell' => 72385, 'roles' => ['healer'],
                    'text' => 'Bleed for 15 s on one player who is not tanking (three on 25-player). Each tick feeds Blood Power.',
                    'timer' => 'EVENT_BOILING_BLOOD',
                ],
                [
                    'spell' => 72737, 'roles' => ['tank', 'healer'],
                    'text' => 'Below 30 % health he attacks faster for the rest of the fight.',
                ],
                [
                    'spell' => 26662,
                    'text' => 'Hard enrage after 8 minutes, on heroic after 6.',
                    'timer' => 'EVENT_BERSERK',
                ],
            ],
        ],
    ],
    'strategy' => [
        'general' => [
            'Melee and tanks at the boss, ranged spread out at least 12 yd away.',
            'Beasts are the ranged group\'s job. Melee never touches them.',
            'Marks cannot be removed. The fewer there are at 30 %, the easier the end.',
        ],
        'tank' => [
            'Taunt on every Rune of Blood.',
            'Stay clear of the beasts: your area attacks pull them into melee.',
        ],
        'healer' => [
            'Marked players take damage with every boss swing; a dead marked player heals him.',
            'Spread out for Blood Nova.',
        ],
        'melee' => [
            'Stay on the boss the whole time. No area attacks while beasts are alive.',
        ],
        'ranged' => [
            'Spread out. On every beast spawn: slow, knock back or stun, then kill.',
        ],
    ],
    'heroic' => 'Enrage after 6 minutes. Beasts gain Scent of Blood 10 s after spawning.',
    'group' => [
        'Rune of Blood swap: the second tank taunts on its own; the bots react to every rune with the first assist tank.',
        'Two Blood Beasts per wave are a lot for a single ranged damage dealer. The paladin stays on the boss; a seventh player (ranged) helps most here.',
        'Each Mark of the Fallen Champion is one of only five players. Push damage, the fewer marks the better.',
    ],
];
