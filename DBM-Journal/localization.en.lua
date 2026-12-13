local _, ns = ...

-- User-facing strings. Other locales can overwrite single keys in their own
-- file loaded after this one; missing keys fall back to the key itself.
local L = setmetatable({}, {
	__index = function(_, key)
		return key
	end,
})
ns.L = L

L.TITLE = "Boss Journal"
L.LOADED = "Boss Journal loaded. Type /dbmj to open it."

L.TAB_OVERVIEW = "Overview"
L.TAB_ABILITIES = "Abilities"
L.TAB_STRATEGY = "Strategy"
L.TAB_TIMERS = "Timers"

L.ROLE_tank = "Tank"
L.ROLE_healer = "Healer"
L.ROLE_melee = "Melee"
L.ROLE_ranged = "Ranged"
L.ROLE_all = "All"
L.ROLE_mine = "Mine"
L.ROLE_auto = "Automatic"
L.ROLE_FILTER = "Role:"
L.MY_ROLE = "My role: %s"
L.MY_ROLE_AUTO = "My role: %s (detected)"

L.HEROIC = "Heroic"
L.SIZE_25 = "25-player"
L.DIFFICULTY_AUTO = "Difficulty follows the raid you are in."
L.DIFF_10N = "10-player"
L.DIFF_25N = "25-player"
L.DIFF_10H = "10-player heroic"
L.DIFF_25H = "25-player heroic"

L.SUMMARY = "Summary"
L.PHASES = "Phases"
L.IMPORTANT_FOR = "Most important for %s"
L.HEROIC_CHANGES = "Heroic mode"
L.HEROIC_ONLY = "heroic only"
L.ONLY_25 = "25-player only"
L.ONLY_10 = "10-player only"
L.VERIFY = "To verify in game"
L.NO_ABILITIES = "No abilities match the current filter."
L.EVERYONE = "everyone"
L.IMPORTANT = "important"

L.STRATEGY_general = "Everyone"
L.STRATEGY_tank = "Tanks"
L.STRATEGY_healer = "Healers"
L.STRATEGY_melee = "Melee"
L.STRATEGY_ranged = "Ranged"

L.TIMER_FIRST = "first"
L.TIMER_REPEAT = "then every"
L.SECONDS = "%s s"
L.COL_ABILITY = "Ability"
L.COL_FIRST = "First"
L.COL_REPEAT = "Repeat"
L.COL_OBSERVED = "Seen"
L.COL_SOURCE = "Source"
L.TIMERS_INTRO = "Server values from the AzerothCore scripts, in seconds. \"Seen\" is what this addon measured in your own fights: "
	.. "first cast after the pull, then shortest to longest gap (number of gaps)."
L.TIMERS_SOURCE = "AzerothCore %s, commit %s"
L.TIMER_CONDITIONAL = "depends on the fight state"
L.NO_TIMERS = "No timed abilities."
L.OBSERVED_NONE = "-"
L.OBSERVED_RESET = "Forget seen values"
L.OBSERVED_RESET_DONE = "Seen timer values for %s were removed."
L.OBSERVED_CALIBRATED = "calibrated"

L.TIP_SPELL_ID = "Spell ID %d"
L.TIP_SHIFT_CLICK = "Shift-click to link in chat"
L.TIP_ARROW = "Has an arrow in Focus mode"
L.TIP_DRAG_SCALE = "Drag to scale"
L.TIP_OPEN_JOURNAL = "Click to open the journal"

L.COMPACT_TITLE = "Boss Journal: compact panel"
L.COMPACT_NONE = "Nothing flagged as important for your role."

L.OPT_PANEL = "Boss Journal"
L.OPT_AREA_GENERAL = "Journal window"
L.OPT_AREA_COMPACT = "Compact panel"
L.OPT_AREA_ROLE = "Role"
L.OPT_OPEN = "Open journal"
L.OPT_RESET_POS = "Reset window positions"
L.OPT_SCALE = "Window scale: %.2f"
L.OPT_COMPACT_SCALE = "Compact panel scale: %.2f"
L.OPT_COMPACT_ENABLED = "Show the compact panel automatically"
L.OPT_COMPACT_TARGET = "Open when I target a boss"
L.OPT_COMPACT_PULL = "Open when a boss fight starts"
L.OPT_COMPACT_COMBAT = "In combat"
L.OPT_COMBAT_show = "Keep it as it is"
L.OPT_COMBAT_shrink = "Shrink to icons and names"
L.OPT_COMBAT_hide = "Hide it"
L.OPT_ROLE = "My role"
L.OPT_ROLE_HINT = "Automatic uses the talent tree with the most points. Feral druids and death knights count as tanks when their talents or their form say so."
L.OPT_OBSERVE = "Measure boss ability timers in my fights"
L.OPT_TEST_COMPACT = "Show compact panel"

L.SLASH_HELP = {
	"/dbmj - open or close the journal",
	"/dbmj compact - show the compact panel for the selected boss",
	"/dbmj role tank|healer|melee|ranged|auto - set your role",
	"/dbmj scale <0.5-1.5> - scale the journal window",
	"/dbmj reset - reset window positions and scale",
	"/dbmj options - open the options panel",
}
L.SLASH_ROLE_SET = "Role set to %s."
L.SLASH_ROLE_BAD = "Unknown role. Use tank, healer, melee, ranged or auto."
L.SLASH_RESET = "Window positions and scale reset."
L.SLASH_NO_BOSS = "No boss selected."
