<?php

return [
    'summary' => 'One phase with a repeating Bone Storm. Tanks stack to share Bone Slice, everyone sidesteps Coldflame and frees impaled players at once.',
    'phases' => [
        [
            'name' => 'Ground',
            'trigger' => 'Pull, and again after every Bone Storm',
            'abilities' => [
                [
                    'spell' => 69055, 'roles' => ['tank'], 'important' => true,
                    'text' => 'Replaces his melee swing. The hit is shared between his target and the two players nearest to it, so the tanks stand on one spot. Switched off during Bone Storm and for 10 s after it.',
                    'timer' => ['event' => 'EVENT_ENABLE_BONE_SLICE', 'first' => 127, 'cd' => false, 'firstNote' => 'enabled after pull'],
                ],
                [
                    'spell' => 69057, 'roles' => ['melee', 'ranged'], 'important' => true,
                    'text' => 'Impales one random player (three on 25-player) on a bone spike. The victim is stunned and takes damage until the spike is destroyed. Switch to spikes immediately.',
                    'heroic' => 'Also cast during Bone Storm.',
                    'timer' => 'EVENT_SPELL_BONE_SPIKE_GRAVEYARD',
                ],
                [
                    'spell' => 69140, 'important' => true,
                    'text' => 'A line of blue fire runs from the boss towards a random player. Step sideways out of its path.',
                    'timer' => 'EVENT_SPELL_COLDFLAME',
                ],
                [
                    'spell' => 26662,
                    'text' => 'Hard enrage after 10 minutes.',
                    'timer' => 'EVENT_ENRAGE',
                ],
            ],
        ],
        [
            'name' => 'Bone Storm',
            'trigger' => '45-50 s after pull, then every 90-95 s',
            'abilities' => [
                [
                    'spell' => 69076, 'important' => true,
                    'text' => 'After a 3 s cast he whirls for 20 s (30 s on 25-player), ignores threat and charges a distant player every 5 s. Spread out and keep away from him.',
                    'timer' => 'EVENT_WARN_BONE_STORM',
                ],
                [
                    'spell' => 72705,
                    'text' => 'Each time he stops after a charge, four Coldflame lines shoot out from him. Do not stand next to the charge target.',
                ],
            ],
        ],
    ],
    'strategy' => [
        'general' => [
            'Stand behind or beside him, never in front unless you tank.',
            'Coldflame: sidestep. Bone spikes: kill at once.',
            'Bone Storm: spread, move away from him, watch for the flame lines where he stops, then regroup.',
        ],
        'tank' => [
            'Both tanks stand on the same spot in front of him so Bone Slice is shared.',
            'After Bone Storm pick him up again and restack. Bone Slice returns 10 s later.',
        ],
        'healer' => [
            'Impaled players take steady damage until they are freed.',
            'Raid damage peaks during Bone Storm; the tanks need little then.',
        ],
        'melee' => [
            'Stay behind him and switch to any spike in reach.',
            'Leave during Bone Storm; chasing him is not worth the damage.',
        ],
        'ranged' => [
            'You reach every spike: free impaled players first.',
            'Spread during Bone Storm so a charge and its flame lines hit as few as possible.',
        ],
    ],
    'heroic' => 'Bone Spike Graveyard keeps coming during Bone Storm. Impaled players cannot run from him, so spikes have top priority then.',
    'group' => [
        'setup' => ['ot' => 'damage'],
        'setupSize' => 10,
        'all' => [
            'On 10-player one tank is enough; the second tank\'s slot goes to another damage dealer.',
            'Damage dealers switch to Bone Spikes at once. With so few players every second on a spike counts, so classes with quick burst (rogue, warrior, mage) shine here.',
            'On 25-player bring the second tank: both stand on the same spot so Bone Slice is shared.',
        ],
        'tank' => [
            'Alone you take every Bone Slice. It returns 10 s after each Bone Storm: pick him up quickly.',
        ],
    ],
];
