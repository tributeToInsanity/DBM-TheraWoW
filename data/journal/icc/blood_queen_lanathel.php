<?php

return [
    'summary' => 'A damage race with a 5:30 enrage. She bites one player, who becomes a vampire with doubled damage and then has to bite the next player. Every two minutes she flies up, fears the raid and rains Bloodbolts.',
    'phases' => [
        [
            'name' => 'Ground',
            'trigger' => 'Pull, and again after each air phase',
            'abilities' => [
                [
                    'spell' => 71726, 'important' => true,
                    'text' => 'Once, 15 s after pull, on the highest damage dealer in her threat list who is not a tank. That player gets Essence of the Blood Queen: double damage, no threat, healing from own damage.',
                    'timer' => 'EVENT_VAMPIRIC_BITE',
                ],
                [
                    'spell' => 70877, 'important' => true,
                    'text' => 'When the Essence runs out the vampire has 15 s (10 s on 25-player) to bite another player who was not bitten yet, or loses control and attacks the raid. Agree on a bite order: strongest damage dealers first, never a tank.',
                ],
                [
                    'spell' => 70838, 'roles' => ['tank', 'healer'], 'important' => true,
                    'text' => 'Damage dealt to her tank is copied to the player standing closest to it. The second tank is that player.',
                ],
                [
                    'spell' => 71623, 'roles' => ['tank', 'healer'],
                    'text' => 'Weapon hit with a bleed on the mirrored player if within 10 yd, otherwise on her tank.',
                    'timer' => 'EVENT_DELIRIOUS_SLASH',
                ],
                [
                    'spell' => 71340, 'important' => true,
                    'text' => 'Links two players (three on 25-player). They and the players around them take growing shadow damage until all linked players stand within 5 yd of each other. Linked players run together at once.',
                    'timer' => 'EVENT_PACT_OF_THE_DARKFALLEN',
                    'arrow' => ['mode' => 'to', 'aura' => 71340, 'show' => 'marked', 'time' => 28],
                ],
                [
                    'spell' => 71264, 'important' => true,
                    'text' => 'One player who is neither tank nor linked leaves a trail of shadow fire for 6 s. Run along the wall, away from the raid.',
                    'timer' => 'EVENT_SWARMING_SHADOWS',
                ],
                [
                    'spell' => 71818, 'roles' => ['ranged', 'healer'],
                    'text' => 'Bolt on two random players (four on 25-player) that also hits those next to them. Ranged players keep some distance from each other.',
                    'timer' => 'EVENT_TWILIGHT_BLOODBOLT',
                ],
                [
                    'spell' => 26662,
                    'text' => 'Hard enrage after 5 minutes 30 seconds.',
                    'timer' => 'EVENT_BERSERK',
                ],
            ],
        ],
        [
            'name' => 'Air',
            'trigger' => '124 s after pull on 10-player, 127 s on 25-player; then every 120 s / 100 s',
            'abilities' => [
                [
                    'spell' => 73070, 'important' => true,
                    'text' => 'She walks to the middle and fears everyone for 4 s, then takes off. Be spread out before the fear lands.',
                    'timer' => ['event' => 'EVENT_AIR_PHASE', 'cd' => 305, 'note' => 'next one counted from her arrival in the middle'],
                ],
                [
                    'spell' => 71772, 'important' => true,
                    'text' => 'In the air she fires Bloodbolts at everyone for 6 s; each bolt also hits players next to its target. Stay spread until she lands. Pact comes 5 s and Swarming Shadows 20 s after landing.',
                ],
            ],
        ],
    ],
    'strategy' => [
        'general' => [
            'Fix the bite order before the pull. Each vampire bites the next player on the list as soon as Frenzied Bloodthirst appears.',
            'Pact: linked players meet in the middle. Swarming Shadows: run along the wall.',
            'Spread out shortly before each air phase and stay spread until she lands.',
        ],
        'tank' => [
            'The second tank stands on top of the first one to take the Blood Mirror and Delirious Slash.',
            'Tanks are never bitten: vampires cause no threat.',
        ],
        'healer' => [
            'Two tanks take full damage the whole time. Vampires heal themselves.',
            'The air phase is the raid damage peak. Fear-breaking tools help: the fear lasts 4 s.',
        ],
        'melee' => [
            'First candidates for the bite. Stay on her, move only for Pact, shadows and the air phase.',
        ],
        'ranged' => [
            'Keep a few yards between each other for the Bloodbolts.',
            'With Swarming Shadows run along the outer wall so the trail stays out of the room.',
        ],
    ],
    'heroic' => 'Same mechanics with higher damage; Pact of the Darkfallen hits harder the longer it lasts.',
    'verify' => [
        'Essence and Bloodthirst durations are client spell data, not script: Essence 60-75 s depending on difficulty, Bloodthirst 15 s on 10-player and 10 s on 25-player. Check in game.',
    ],
    'group' => [
        'all' => [
            'Tanks are never bitten, so a group of five has three players to bite. When every vampire still needs a fresh target and none is left, one loses control: kill her before that, or bring a sixth and seventh player as extra bite targets.',
            'The bots bite and handle Pact of the Darkfallen by themselves.',
            'The air phase fear lasts 4 s: a priest\'s Fear Ward or a shaman\'s Tremor Totem shortens it.',
            'The second tank stands on top of the main tank for Blood Mirror.',
        ],
        'melee' => [
            'You are a likely first bite target: as a vampire, bite the next player on time.',
        ],
        'ranged' => [
            'You are a likely first bite target: as a vampire, bite the next player on time.',
        ],
    ],
];
