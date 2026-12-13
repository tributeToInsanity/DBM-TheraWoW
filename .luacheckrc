-- luacheck configuration for the TheraWoW additions (WoW 3.3.5a, Lua 5.1).
--
-- Only names that exist in the 3.3.5a client are listed, so a Retail or
-- Classic API (C_Timer, C_*, Mixin, Enum, ...) shows up as an undefined
-- global. Add a name here only after checking it against the 3.3.5a FrameXML.
--
-- Run from the repository root:  luacheck DBM-Journal data/generated tools/journal-test

std = "lua51"
max_line_length = 160
codes = true
-- Methods keep their self argument even when they do not need it.
ignore = { "212/self" }

exclude_files = {
	".refs",
	"tools/ac-extract/vendor",
	"**/Libs",
}

-- Generated data: long text lines are expected.
files["DBM-Journal/Data"] = { max_line_length = false }
files["data/generated"] = { max_line_length = false, globals = { "DBMJ_Generated" } }

-- The headless test harness fakes the client API, so it defines those globals.
files["tools/journal-test"] = { ignore = { "111", "112", "113", "121", "122", "131", "142", "143", "212", "431", "432" } }

globals = {
	-- DBM-Journal
	"DBMJ",
	"DBMJ_DB",
	"DBMJ_Data",
	"SlashCmdList",
	"SLASH_DBMJOURNAL1",
	"SLASH_DBMJOURNAL2",
	"UISpecialFrames",
	-- DBM-GUI keeps the selected panel in a field of its window.
	"DBM_GUI_OptionsFrame",
}

read_globals = {
	-- Group, map position and combat log flags (DBM-Journal/Arrows.lua)
	"COMBATLOG_OBJECT_TYPE_PLAYER",
	"GetPlayerMapPosition",
	"UnitInParty",
	"UnitInRaid",
	"UnitName",
	-- Lua extensions of the WoW client
	"bit",
	"tinsert",
	"tremove",
	"wipe",
	"strsplit",

	-- Libraries and addons
	"LibStub",
	"DBM",
	"DBM_GUI",
	"ElvUI", -- optional; only DBM-Journal/UI/Skin.lua looks at it

	-- Frames and font objects
	"UIParent",
	"GameTooltip",
	"DEFAULT_CHAT_FRAME",
	"GameFontHighlightSmall",

	-- Widget API
	"CreateFrame",
	"PlaySound",
	"GetCursorPosition",
	"IsShiftKeyDown",
	"IsAltKeyDown",
	"ChatEdit_InsertLink",
	"UIDropDownMenu_CreateInfo",
	"UIDropDownMenu_AddButton",
	"UIDropDownMenu_Initialize",
	"UIDropDownMenu_SetWidth",
	"UIDropDownMenu_SetText",

	-- Game state
	"GetTime",
	"GetSpellInfo",
	"GetSpellLink",
	"GetRealZoneText",
	"GetInstanceInfo",
	"GetAddOnMetadata",
	"IsAddOnLoaded",
	"GetNumTalentTabs",
	"GetTalentTabInfo",
	"GetActiveTalentGroup",
	"UnitExists",
	"UnitIsPlayer",
	"UnitIsDead",
	"UnitGUID",
	"UnitClass",
	"UnitAffectingCombat",
}
