<?php

return [
    'summary' => 'One phase. The boss is tanked in place while portals and volcanoes add demons every minute. Two debuffs need a fast reaction: Incinerate Flesh is healed off, Legion Flame is carried out of the raid.',
    'phases' => [
        [
            'name' => 'Fight',
            'trigger' => 'Pull',
            'abilities' => [
                [
                    'spell' => 66237, 'roles' => ['healer'], 'important' => true,
                    'text' => 'One player gets a debuff that swallows healing. If it is not healed away within 15 s it explodes on the whole raid. All healers switch to that player.',
                    'timer' => 'EVENT_SPELL_INCINERATE_FLESH',
                ],
                [
                    'spell' => 66197, 'important' => true,
                    'text' => 'One player drops fire under its feet every second for a few seconds. Run to the wall and along it, away from everyone.',
                    'timer' => 'EVENT_SPELL_LEGION_FLAME',
                    'arrow' => ['mode' => 'away', 'aura' => 66197, 'distance' => 10],
                ],
                [
                    'spell' => 66228, 'important' => true,
                    'text' => 'He gains stacks that raise his magic damage a lot. Dispel, purge or spellsteal them immediately.',
                    'timer' => 'EVENT_SPELL_NETHER_POWER',
                ],
                [
                    'spell' => 66532, 'roles' => ['tank', 'melee', 'ranged'], 'important' => true,
                    'text' => '2.5 s cast on the tank with a burn afterwards. Interrupt it; if one gets through, dispel the burn.',
                    'timer' => 'EVENT_SPELL_FEL_FIREBALL',
                ],
                [
                    'spell' => 66528, 'roles' => ['healer'],
                    'text' => 'Chain lightning from a random player to others near it. Keep a few yards apart.',
                    'timer' => 'EVENT_SPELL_FEL_LIGHTNING',
                ],
                [
                    'spell' => 66269, 'important' => true,
                    'text' => 'A portal brings a Mistress of Pain. Tank her; she leaps on players and holds them (Spinning Pain Spike) and hits through armor.',
                    'heroic' => 'The portal stays and keeps spawning until it is destroyed. Her Mistress\' Kiss locks a caster\'s next spell school: those players stop casting for a moment.',
                    'timer' => ['event' => 'EVENT_SUMMON_NETHER_PORTAL', 'cd' => false, 'note' => 'alternates with the volcano, 60 s apart'],
                ],
                [
                    'spell' => 66258, 'important' => true,
                    'text' => 'A volcano brings Felflame Infernals. They charge random players and leave fire where they land. Kill them at range.',
                    'heroic' => 'The volcano stays and keeps spawning until it is destroyed.',
                    'timer' => ['event' => 'EVENT_SUMMON_VOLCANO', 'first' => 180, 'firstNote' => 'after the Nether Portal'],
                ],
            ],
        ],
    ],
    'strategy' => [
        'general' => [
            'Adds die first, then back to the boss.',
            'Incinerate Flesh: heal the target. Legion Flame: run out and along the wall.',
            'Remove Nether Power, interrupt Fel Fireball.',
        ],
        'tank' => [
            'One tank on the boss, the other picks up the Mistress and collects loose Infernals.',
        ],
        'healer' => [
            'Incinerate Flesh has priority over everything else for a few seconds.',
            'Purge or dispel Nether Power if you can.',
        ],
        'melee' => [
            'Interrupt Fel Fireball in turns. Switch to the Mistress as she appears.',
        ],
        'ranged' => [
            'Infernals are yours. Mages spellsteal Nether Power.',
        ],
    ],
    'heroic' => 'Portal and volcano are attackable objects that keep spawning demons until they are destroyed: they become the first kill target.',
    'verify' => [
        'No enrage is scheduled in the boss script although a Berserk spell is declared.',
    ],
];
