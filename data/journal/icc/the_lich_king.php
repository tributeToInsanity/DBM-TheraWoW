<?php

return [
    'summary' => 'Three phases separated by two one-minute transitions at 70 % and 40 %. Each phase punishes one mistake with a wipe: Necrotic Plague in phase 1, Defile and Val\'kyr in phase 2, Vile Spirits and Defile in phase 3. At 10 % the fight is won.',
    'phases' => [
        [
            'name' => 'Phase 1',
            'trigger' => 'End of the intro, until 70 %',
            'abilities' => [
                [
                    'spell' => 70541, 'roles' => ['healer'], 'important' => true,
                    'text' => '2 s cast: shadow damage to everyone, followed by a growing damage-over-time effect that only ends when the player is healed above 90 %. Also used in phase 2.',
                    'timer' => 'EVENT_INFEST',
                ],
                [
                    'spell' => 70337, 'important' => true,
                    'text' => 'Plague on a random player for 15 s. When it is dispelled it jumps to the nearest unit with one stack less; when it runs out or its host dies it jumps with one stack more, and each jump makes the Lich King stronger. Run to the Shambling Horror, then get dispelled, so it jumps to the add.',
                    'timer' => 'EVENT_NECROTIC_PLAGUE',
                ],
                [
                    'spell' => 70372, 'roles' => ['tank'], 'important' => true,
                    'text' => 'Large add for the second tank. Its Shockwave is a frontal cone, so it is turned away from the raid; its Enrage has to be removed or survived with cooldowns.',
                    'heroic' => 'Below 20 % health the Horror goes into a frenzy.',
                    'timer' => 'EVENT_SUMMON_SHAMBLING_HORROR',
                ],
                [
                    'spell' => 70358, 'roles' => ['tank'],
                    'text' => 'Three small ghouls. The second tank collects them next to the Horror; they are useful hosts for the plague.',
                    'timer' => 'EVENT_SUMMON_DRUDGE_GHOUL',
                ],
                [
                    'spell' => 73539, 'heroicOnly' => true, 'roles' => ['ranged', 'healer'], 'important' => true,
                    'text' => 'Heroic only: a trap forms under a random player and goes off shortly after, throwing everyone close off the platform. Move away from it immediately.',
                    'timer' => 'EVENT_SHADOW_TRAP',
                ],
                [
                    'spell' => 47008,
                    'text' => 'Hard enrage after 15 minutes.',
                    'timer' => 'EVENT_BERSERK',
                ],
            ],
        ],
        [
            'name' => 'Transition',
            'trigger' => 'At 70 % and at 40 %; he walks to the middle',
            'abilities' => [
                [
                    'spell' => 68981, 'important' => true,
                    'text' => 'A storm around the middle for 60 s. Everyone runs to the outer ring and stays there.',
                ],
                [
                    'spell' => 69200, 'roles' => ['tank'], 'important' => true,
                    'text' => 'Rips a spirit out of a random player; it starts attacking 3 s later. Tanks pick it up and face it away: its Soul Shriek is a cone that silences for 5 s. Spirits still alive when the phase ends come along.',
                    'timer' => ['event' => 'EVENT_SUMMON_RAGING_SPIRIT', 'first' => 948, 'cd' => 1094, 'firstNote' => 'after Remorseless Winter', 'note' => '20 s above 40 % health, 15 s in the second transition'],
                ],
                [
                    'spell' => 69104, 'roles' => ['ranged'], 'important' => true,
                    'text' => 'A sphere floats towards a player and knocks back whoever it reaches, possibly off the platform. Ranged players kill each one on the way.',
                    'timer' => ['event' => 'EVENT_SUMMON_ICE_SPHERE', 'first' => 947, 'firstNote' => 'after Remorseless Winter'],
                ],
                [
                    'spell' => 72133, 'roles' => ['healer'],
                    'text' => 'Cone towards a random player with a short stacking damage effect. Do not all stand in one clump on the ring.',
                    'timer' => ['event' => 'EVENT_PAIN_AND_SUFFERING', 'first' => 946, 'firstNote' => 'after Remorseless Winter'],
                ],
                [
                    'spell' => 72262, 'important' => true,
                    'text' => 'Ends the transition: the outer ring breaks away. Run back to the middle as soon as the storm fades. The next phase starts with this cast.',
                    'timer' => ['event' => 'EVENT_QUAKE', 'first' => 945, 'firstNote' => 'after Remorseless Winter'],
                ],
            ],
        ],
        [
            'name' => 'Phase 2',
            'trigger' => 'After the first Quake, until 40 %',
            'abilities' => [
                [
                    'spell' => 72762, 'important' => true,
                    'text' => '2 s cast, then a dark pool appears under a random player and grows every time it damages someone. The target runs out of the raid before the cast ends; nobody ever stands in or crosses it.',
                    'timer' => ['event' => 'EVENT_DEFILE', 'first' => 1024, 'cd' => 1123, 'firstNote' => 'after Quake', 'note' => 'shifted by a few seconds when it would collide with Val\'kyr'],
                ],
                [
                    'spell' => 69037, 'important' => true,
                    'text' => 'One Val\'kyr (three on 25-player) grabs a player and carries it to the edge to drop it. Stack in the middle before they spawn so the way is long, then slow, stun and kill them.',
                    'heroic' => 'A Val\'kyr drops its player at 50 % health, stays in the air and casts Life Siphon until it is killed.',
                    'timer' => ['event' => 'EVENT_SUMMON_VALKYR', 'first' => 1022, 'firstNote' => 'after Quake'],
                ],
                [
                    'spell' => 69409, 'roles' => ['tank', 'healer'], 'important' => true,
                    'text' => 'On the current tank: a heavy shadow hit after 5 s, and he attacks much faster for 5 s after that. The other tank taunts right after the cast, or the hit is covered with a cooldown.',
                    'timer' => ['event' => 'EVENT_SOUL_REAPER', 'first' => 1023, 'cd' => 1136, 'firstNote' => 'after Quake'],
                ],
                [
                    'spell' => 70541, 'name' => 'Infest (phase 2)', 'roles' => ['healer'],
                    'text' => 'Continues as in phase 1.',
                    'timer' => ['event' => 'EVENT_INFEST', 'first' => 1021, 'firstNote' => 'after Quake'],
                ],
            ],
        ],
        [
            'name' => 'Phase 3',
            'trigger' => 'After the second Quake, until 10 %',
            'abilities' => [
                [
                    'spell' => 70498, 'important' => true,
                    'text' => 'Ten spirits appear above the platform, hover for a while and then fly at players and explode. Move away from where they come down, slow them and kill them before they arrive.',
                    'timer' => ['event' => 'EVENT_VILE_SPIRITS', 'first' => 1038, 'firstNote' => 'after the second Quake'],
                ],
                [
                    'spell' => 68980, 'important' => true,
                    'text' => 'Normal mode: he channels on one player for 6 s. A survivor is pulled into Frostmourne and fights the Spirit Warden next to Terenas Menethil there: damage dealers kill the warden, healers heal Terenas, Soul Rip is interrupted.',
                    'timer' => ['event' => 'EVENT_HARVEST_SOUL', 'first' => 1039, 'cd' => 1165, 'firstNote' => 'after the second Quake'],
                ],
                [
                    'spell' => 73654, 'heroicOnly' => true, 'important' => true,
                    'text' => 'Heroic only: the whole raid is pulled into Frostmourne for about 45 s and has to dodge the spirit bombs falling there. Back outside he opens with a Defile at once.',
                    'timer' => ['event' => 'EVENT_HARVEST_SOULS', 'first' => 1039, 'cd' => 1181, 'firstNote' => 'after the second Quake'],
                ],
                [
                    'spell' => 72762, 'name' => 'Defile (phase 3)', 'important' => true,
                    'text' => 'Continues as in phase 2. Together with Vile Spirits it leaves little room: place each pool at the edge.',
                    'timer' => ['event' => 'EVENT_DEFILE', 'first' => 1037, 'cd' => 1123, 'firstNote' => 'after the second Quake'],
                ],
                [
                    'spell' => 69409, 'name' => 'Soul Reaper (phase 3)', 'roles' => ['tank', 'healer'],
                    'text' => 'Continues as in phase 2.',
                    'timer' => ['event' => 'EVENT_SOUL_REAPER', 'first' => 1036, 'cd' => 1136, 'firstNote' => 'after the second Quake'],
                ],
                [
                    'spell' => 72350,
                    'text' => 'At 10 % he kills the whole raid. That is the scripted ending: wait for the resurrection and finish him.',
                ],
            ],
        ],
    ],
    'strategy' => [
        'general' => [
            'Phase 1: take the plague to the adds before it is dispelled. Bring him to 70 % only with the adds nearly dead.',
            'Transitions: outer ring, spread a little, kill spheres and spirits, back to the middle before Quake.',
            'Phase 2: stack in the middle for Val\'kyr, and the Defile target runs out. Never stand in Defile.',
            'Phase 3: spirits and Defile at the same time. Keep the middle clean and keep moving as a group.',
        ],
        'tank' => [
            'Phase 1: one tank on him, one on the Horror and ghouls, Horror facing away.',
            'Transitions: each tank takes Raging Spirits and turns them away from the raid.',
            'Phases 2 and 3: swap on Soul Reaper, or use a cooldown for the hit and the haste after it.',
        ],
        'healer' => [
            'Infest: bring everyone above 90 % quickly, starting with the weakest.',
            'Dispel Necrotic Plague only when its carrier stands at the adds.',
            'Soul Reaper lands 5 s after the cast: have a big heal or a shield ready then.',
        ],
        'melee' => [
            'Phase 1: help on the Horror when it gets low before 70 %.',
            'Phase 2: stun and slow Val\'kyr at once; you are closest when the raid is stacked.',
        ],
        'ranged' => [
            'Ice Spheres in the transitions and Vile Spirits in phase 3 are yours.',
            'If Defile targets you, move first and cast afterwards.',
        ],
    ],
    'heroic' => 'Shadow Trap in phase 1, Val\'kyr that survive to 50 % and siphon life, and Harvest Souls taking the whole raid into Frostmourne in phase 3. Raging Spirits and Pain and Suffering come faster.',
    'verify' => [
        'The walk to the middle before each Remorseless Winter is movement driven; transition timers are counted from the cast, not from 70 % / 40 %.',
        'Vile Spirits: the client tooltip says they attack after 30 s, the script activates each spirit 15 s after it spawns. Check in game.',
        'How long the raid stays in Frostmourne on heroic depends on Terenas\' 40 s cast plus travel; the script has a 55 s fallback.',
    ],
    'group' => [
        'all' => [
            'Phase 1: the main tank holds him, the second tank takes the Shambling Horror and the ghouls.',
            'Necrotic Plague is a disease: priests, paladins and shamans can remove it once its carrier stands at the adds.',
            'Transitions: ranged damage dealers kill the ice spheres.',
            'Phases 2 and 3: tank swap on Soul Reaper. Everybody switches to a Val\'kyr carrying a player.',
            'Infest stops once a player is above 90 %: shields and heal-over-time spells (Discipline priest, restoration druid) get there fastest.',
            'Sixth player (healer) for Infest and Soul Reaper, seventh (ranged) for spheres and Val\'kyr.',
        ],
        'melee' => [
            'With only one ranged damage dealer, help with the ice spheres using whatever ranged attacks your class has.',
        ],
        'ranged' => [
            'Ice spheres are your first target in every transition.',
        ],
    ],
];
