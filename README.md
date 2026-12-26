# DBM for TheraWoW

Deadly Boss Mods for WoW 3.3.5a, adjusted for the private server TheraWoW (AzerothCore with Playerbots). This is a
fork of [DBM-Chromiecraft](https://github.com/5Buttons/DBM-Chromiecraft); everything upstream offers still works the
same. The fork adds:

- **Boss Journal** (`DBM-Journal`): an in-game guide for every boss of Icecrown Citadel and Trial of the Crusader,
  explained below.
- **Timers that follow the server's scripts**: the Icecrown Citadel and Trial of the Crusader modules use the values
  from the AzerothCore boss scripts instead of values measured on other servers.

**[Download the latest release](https://github.com/tributeToInsanity/DBM-TheraWoW/releases/latest)**: close the
game and unpack the zip into `Interface/AddOns`. It holds only the `DBM-*` addon folders. Delete older DBM folders
there first; your settings in the `WTF` folder are kept.

Installation with backups, the tooling behind the timers and how the values were checked:
[README-THERAWOW.md](README-THERAWOW.md). Every change to upstream files: [CHANGES-THERAWOW.md](CHANGES-THERAWOW.md).

## The Boss Journal

The journal explains each fight before you pull it and reminds you of what matters for your role during it. It
covers the twelve bosses of Icecrown Citadel and the five encounters of Trial of the Crusader, on 10- and 25-player,
normal and heroic.

### Opening it

- Type `/dbmj`, or right-click DBM's minimap icon (left-click still opens DBM's own options).
- Or use `/dbm` → "Boss Journal" → "Open journal".

The journal opens on the boss you have targeted. When you have just entered Icecrown Citadel or the Trial of the
Crusader it opens on that raid's first boss; otherwise on whatever you looked at last.

### The window

On the left you pick the raid and the boss. On the right, above the content, are two checkboxes, "Heroic" and
"25-player". Inside a raid they follow the difficulty you are in; outside they let you read up on any difficulty.
Abilities that do not exist on the chosen difficulty are left out, and the abilities show their heroic notes only
on heroic.

The content has five tabs:

| Tab | What it shows |
|---|---|
| **Overview** | A short summary of the fight, the abilities that matter most for your role, the phases and what starts each one, and what heroic mode changes. |
| **Abilities** | Every ability, sorted by phase: icon, name, what it does and what to do about it, which roles it concerns, and its timer. Important abilities have an orange bar on the left and a gold name. |
| **Strategy** | Instructions for everyone, then for your role (or for every role). |
| **Timers** | When each ability is cast according to the server's script: the first time after the pull and how often after that, in seconds, with the script line it comes from. The "Seen" column shows what the journal measured in your own fights. |
| **Group** | A suggested group for a small bot party (Icecrown Citadel only so far), seen from your current role: what this fight needs plus notes for your role, then the five-player setup for this fight with your own slot marked and bots in the others (one tank is enough for the first four bosses on 10-player, Valithria takes a second healer), what a 6th and 7th player add, and how the bots split the work. |

Hover over an ability icon for the spell tooltip and its spell ID; Shift-click it to link the spell in chat. Drag
the title bar to move the window and the corner grip to scale it.

### Your role

The journal tailors what it shows to your role: tank, healer, melee or ranged.

- By default it detects the role from the talent tree with the most points. Feral druids and death knights count as
  tanks when their talents or their current form say so.
- Set it by hand with `/dbmj role tank`, `healer`, `melee` or `ranged`; `/dbmj role auto` goes back to detection.
  The options panel has the same setting.
- On the Abilities and Strategy tabs a "Role:" filter switches between "Mine", "All" and each single role. That is
  handy for reading up on what your healers or tanks have to do.

### Compact panel

A small panel with the boss summary and the few abilities that are most important for your role (five at most).
It opens by itself when you target a boss and when a boss fight starts. It closes again when the fight ends, or
when you drop the target outside combat. In combat it shrinks to icons and names by default, so it does not cover the screen. Clicking its
title opens the full journal on that boss. `/dbmj compact` opens it by hand for the selected boss; a panel opened
that way stays until you close it.

In the options you can turn the automatic panel off, choose whether targeting or the pull opens it, and pick what
it does in combat: keep it as it is, shrink it, or hide it.

### Focus mode

DBM shows a lot of warnings and bars that do not concern every role. With Focus mode on (`/dbmj focus on`, or the
checkbox in the options) the journal switches off DBM's warnings and timers for abilities that it does not mark as
important for your role.

- Berserk, pull and phase timers always stay on, and so does everything the journal has no entry for.
- While Focus mode is active, the affected switches show as unchecked in DBM's boss options.
- `/dbmj focus off` turns all of them back on. At logout they are put back as well, so DBM always saves your own
  settings. If the game crashes, they are restored at the next login.

### Arrows

For some abilities you have to run to or away from a marked player: Gas Spore on Festergut, Pact of the Darkfallen
on Blood-Queen Lana'thel, Volatile Ooze Adhesive (run to the victim) and Gaseous Bloat (keep away) on Professor
Putricide, Frost Beacon on Sindragosa, Legion Flame on Lord Jaraxxus and Pursued by Anub'arak. While a raid member carries such a debuff, DBM's arrow
points you to them or away from them. The ability's tooltip in the journal says which. An arrow that a DBM boss
module shows itself always takes precedence. Turn arrows off with `/dbmj arrows off`.

### Measured timers

During your own boss fights the journal notes when each ability was actually cast. The Timers tab shows this in the
"Seen" column: the first cast after the pull, then the shortest to the longest gap between casts and how many gaps
were measured. This shows quickly whether the server behaves like its script. Values marked "calibrated" come from
recorded fights that were analysed with the repository's tools. "Forget seen values" below the table clears the
measurements for that boss; the options panel can switch measuring off entirely.

### ElvUI

With ElvUI loaded, the journal and the compact panel take on ElvUI's look. `/dbmj skin off` and a `/reload` bring
back the plain look. Without ElvUI nothing changes.

### Commands

| Command | Does |
|---|---|
| `/dbmj` | open or close the journal |
| `/dbmj compact` | show the compact panel for the selected boss |
| `/dbmj role tank\|healer\|melee\|ranged\|auto` | set your role |
| `/dbmj focus [on\|off]` | Focus mode |
| `/dbmj arrows [on\|off]` | arrows to or away from marked players |
| `/dbmj scale <0.5-1.5>` | scale the journal window |
| `/dbmj skin [on\|off]` | ElvUI look (needs a `/reload`) |
| `/dbmj reset` | reset window positions and scale |
| `/dbmj options` | open the options panel |

`/dbmjournal` works as well. All settings are also in `/dbm` → "Boss Journal".

---

## DBM for Chromiecraft/Azerothcore

This project continues Balleny's DBM for Chromiecraft/AzerothCore based on the Warmane DBM by [Zidras](https://github.com/Zidras/DBM-Warmane).

[Download](https://github.com/5Buttons/DBM-Chromiecraft/archive/refs/heads/main.zip)


## ❗Important❗

- The Rangeradar requires the Dungeon Map patch by Trimitor to work: https://forum.warmane.com/showthread.php?t=424250

<img width="186" height="213" alt="image" src="https://github.com/user-attachments/assets/686932c7-1093-4af2-95c9-ac02ab11fe7c" />



- Only English localization is fully supported.

- If you encounter any issues or miss features on bosses/dungeons please report them here on Github.

## 🌟 Credit to:

- [Zidras](https://github.com/Zidras/DBM-Warmane) 
- [Bellany/Lys](https://github.com/balleny/DBM)
- Cafe/Proxi from TeaTime

<details>
<div align="center">

# DBM-Warmane (3.3.5a)

[![Game Version](https://img.shields.io/badge/wow-3.3.5-blue.svg)](https://github.com/Zidras/DBM-Warmane)
[![GitHub Actions](https://github.com/Zidras/DBM-Warmane/workflows/lint/badge.svg?branch=main&event=push)](https://github.com/Zidras/DBM-Warmane/actions?query=workflow%3Alint+branch%3Amain)
[![Twitch](https://img.shields.io/twitch/status/the_zidras?style=social)](https://www.twitch.tv/the_zidras)
[![Discord](https://img.shields.io/discord/598993375479463946.svg?label=&logo=discord&logoColor=ffffff&color=7389D8&labelColor=6A7EC2)](https://discord.gg/CyVWDWS)
[![PayPal](https://img.shields.io/endpoint?url=https://www.stormfx.com/img/svg/paypal.json)](https://paypal.me/zidras)


</div>

Core addon backport from retail by Barsoomx: (https://github.com/Barsoomx/DBM-wowcircle).

This repository aims to deliver more accurate timers and features from retail to all four Warmane WotLK realms - Icecrown, Lordaeron, Frostmourne and Onyxia.

# What's new?
- Boss modules now have dedicated fields for type of bar and associated voice speech (countdown for bars, and sound on Special Warnings)
![image](https://user-images.githubusercontent.com/10605951/120121605-44e74c00-c19c-11eb-809b-7ceaee2336c8.png)
- Support for Voice Packs:
![image](https://user-images.githubusercontent.com/10605951/120121681-bf17d080-c19c-11eb-9c5c-77e131e92c14.png)
- Integration with Bunny's Weakauras backport:
![image](https://user-images.githubusercontent.com/10605951/130357929-c8cb1cb7-e5ff-40bf-a36f-2587d966bca5.png)
- And more!

## Support
If you would like to show your appreciation for my work (**which is by no means required**), you can donate in two ways:
- [**Streamelements**](https://streamelements.com/the_zidras/tip): your Twitch name will show on my stream at the time of the donation, and in the widget as the latest donation!
- [**PayPal**](https://paypal.me/zidras).

# HOW TO INSTALL FOR THE FIRST TIME
**Disclaimer: If you have used DBM before and you wish to save old DBM profiles, backup your WTF folder, because we will be performing a clean install as this is a retail backport and therefore it is not compatible with 2010's version of DBM. To proceed with the clean installation process, do the following steps:**

1. On your addons folder (Interface/Addons), select every DBM folder (everything that starts with DBM-) and **delete** them.
2. On your SavedVariables folder (WTF/Account/[AccountName]/SavedVariables), select every DBM file (everything that starts with DBM-) and **delete** them. **THIS STEP WILL REMOVE YOUR DBM CONFIGURATIONS/PROFILES!**
3. On **each** of your Characters SavedVariables folder (WTF/Account/[AccountName]/[ServerName]/[CharacterName]/SavedVariables). Select every DBM file (everything that starts with DBM-) and **delete** them. **THIS STEP WILL REMOVE YOUR DBM CONFIGURATIONS/PROFILES!**

**With no remnants of old DBM files we are now ready to start the installation process.**

1. Download the addon from the **main** repository (https://github.com/Zidras/DBM-Warmane/archive/refs/heads/main.zip).
2. Inside the zip file, open DBM-Warmane-main. Copy/Paste all those folders (DBM-Core, DBM-GUI, etc) into your addons folder (Interface/Addons). DO NOT put the DBM-Warmane-main folder directly into the addon folder, it will not work.
3. Load your game client into your character selection screen. On the bottom left corner, click AddOns and enable all the DBM entries like so:
![image](https://user-images.githubusercontent.com/10605951/127546459-1dd1eb99-8360-40c2-9ffa-093e365cd01b.png)
![image](https://user-images.githubusercontent.com/10605951/127546757-e086103a-34bd-48c5-8555-a734031e1ecc.png)

# HOW TO KEEP THE ADDON UPDATED
Updating DBM follows the standard procedure that applies to any addon installation. Everytime there are new changes*, do these steps:
1. Download the addon from the **main** repository (https://github.com/Zidras/DBM-Warmane/archive/refs/heads/main.zip).
2. Inside the zip file, open DBM-Warmane-main. Select all the folders (DBM-Core, DBM-GUI, etc) and press Copy (Ctrl+C).
3. (**Advisable**) On your addons folder (Interface/Addons), before pasting, select the DBM folders that are there and delete them (you will not lose your profiles doing this, don't worry - those are on WTF folder and there is no need to touch that anymore). This ensures that there is no remnant file that could potentially conflict with latest releases.
4. On your addons folder (Interface/Addons), Paste (Ctrl+V) the previously copied folders here. DO NOT put the DBM-Warmane-main folder directly into the addon folder, it will not work.

*To know when there are changes, you can Star/Watch this repository on GitHub (this requires a GitHub account) to receive notifications. Additionally, you can join the [Discord](https://discord.gg/CyVWDWS) server where there is a dedicated channel that posts everytime there is a new commit.

# QUICK START
To open the options window, type `/dbm` into your chat and hit enter or use the minimap icon. For more commands, type `/dbm help`.

# Problems
* If you've discovered something that's clearly wrong, or if you get an error, please create a [ticket](https://github.com/Zidras/DBM-Warmane/issues).
* If the problem is related to a boss mechanic or timer, a [Transcriptor](https://github.com/Zidras/Transcriptor-WOTLK) log (with debug level 3) will be required - instructions can be found [here](https://github.com/Zidras/Transcriptor-WOTLK#how-to-use).
* Feel free to join our [Discord](https://discord.gg/CyVWDWS) to talk, get help and discuss anything DBM related!
</details>
