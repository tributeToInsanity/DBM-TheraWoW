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
        'setup' => ['ot' => 'damage'],
        'setupSize' => 10,
        'all' => [
            'On 10-player one tank is enough. Rune of Blood then stays on that tank: the healer covers it.',
            'Two Blood Beasts per wave. A hunter is the best extra damage dealer here: Frost Trap, Concussive Shot and Misdirection keep them away from everyone. Frost mages and death knights (Chains of Ice) slow them too.',
            'Each Mark of the Fallen Champion is one of only five players. Push damage, the fewer marks the better.',
            'On 25-player bring the second tank and swap on every Rune of Blood; the bots do it with the first assist tank.',
        ],
        'tank' => [
            'Alone you keep every Rune of Blood. Face him away and keep the beasts off you.',
        ],
        'melee' => [
            'Stay on the boss: melee never touches the beasts.',
        ],
        'ranged' => [
            'The beasts are yours: slow them and kill them before they reach anyone.',
        ],
    ],
];
