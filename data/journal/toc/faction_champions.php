<?php

return [
    'summary' => 'A fight against a team of enemy faction characters that behave like players: they have no threat table worth the name, use crowd control, dispels, interrupts and their escape tools. Six of them on 10-player, ten on 25-player, drawn at random.',
    'phases' => [
        [
            'name' => 'Fight',
            'trigger' => 'Pull',
            'abilities' => [
                [
                    'name' => 'No tanking', 'icon' => 'Interface\\Icons\\Ability_Warrior_Defensivestance', 'important' => true,
                    'text' => 'Champions attack whoever they like, mostly cloth wearers and healers. Taunts only work for a moment. Tanks act as crowd controllers and peelers.',
                ],
                [
                    'name' => 'Focus one target', 'icon' => 'Interface\\Icons\\Ability_Hunter_SniperShot', 'important' => true,
                    'text' => 'Mark a kill target and put everything on it together with stuns and healing reduction. Champions use defensive cooldowns and their trinket, so a kill needs a burst after those are spent.',
                ],
                [
                    'name' => 'Control the rest', 'icon' => 'Interface\\Icons\\Spell_Nature_Polymorph', 'important' => true,
                    'text' => 'Crowd control works with diminishing returns, as on players. Keep the enemy healers sheeped, feared, cycloned or interrupted while the kill target dies.',
                ],
            ],
        ],
    ],
    'strategy' => [
        'general' => [
            'Usual order: a healer or the most dangerous damage dealer first, the sturdy melee last.',
            'Use your own trinkets and dispels as in a battleground. Purge their shields and heal-over-time effects.',
            'Save the big cooldowns for the first kill; the fight gets easier with every champion down.',
        ],
        'tank' => [
            'Stay on the enemy melee that chase your healers: stun, slow and interrupt them.',
        ],
        'healer' => [
            'Expect to be the target. Stand near your tanks, dispel crowd control on the others, keep moving.',
        ],
        'melee' => [
            'Stick to the kill target with interrupts and healing reduction.',
        ],
        'ranged' => [
            'Crowd control first, damage second. Keep one enemy healer out of the fight at all times.',
        ],
    ],
    'heroic' => 'Same mechanics with more health and damage; crowd control and focus matter more.',
    'verify' => [
        'The champions\' abilities have their own timers per class in the script; they are listed in reports/timer-diff-toc.md and left out here.',
        'With one player and four bots this encounter behaves very differently; check how the bots pick targets.',
    ],
];
