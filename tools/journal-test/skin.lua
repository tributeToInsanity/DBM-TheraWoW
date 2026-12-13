-- Headless tests for the ElvUI look of DBM-Journal (DBM-Journal/UI/Skin.lua).
-- run.lua starts this file in a process of its own, because ElvUI has to be
-- there before the addon loads. To run it alone, from the repository root:
--
--     lua5.1 tools/journal-test/skin.lua
--
-- ElvUI itself is faked by stub.installElvUI() in wow_stub.lua. The tests show
-- that the journal hands the right objects to ElvUI at the right time and
-- survives an ElvUI that misbehaves. How it looks can only be seen in game.

local here = arg[0]:match("^(.*)/[^/]*$") or "."
local root = here .. "/../.."
local stub = dofile(here .. "/wow_stub.lua")

local passed, failed = 0, 0
local function test(name, fn)
	local ok, message = xpcall(fn, debug.traceback)
	if ok then
		passed = passed + 1
	else
		failed = failed + 1
		io.write("FAIL  ", name, "\n", message, "\n\n")
	end
end
local function eq(actual, expected, what)
	if actual ~= expected then
		error((what or "value") .. ": expected " .. tostring(expected) .. ", got " .. tostring(actual), 2)
	end
end

-- ElvUI is loaded, but like in the client it is not set up before PLAYER_LOGIN is over.
local elvui = stub.installElvUI()
local ns = stub.loadAddon(root .. "/DBM-Journal", "DBM-Journal")
local L = ns.L
setmetatable(L, {
	__index = function(_, key)
		error("missing localization key " .. tostring(key), 2)
	end,
})

local function slash(text)
	SlashCmdList["DBMJOURNAL"](text)
end

-- The call that skinned an object, or nil.
local function callFor(object)
	local found
	for _, call in ipairs(elvui.calls) do
		if call[2] == object then
			assert(not found, "skinned twice: " .. tostring(object.__name))
			found = call
		end
	end
	return found
end

test("the option is on by default and ElvUI is detected", function()
	eq(ns.db.elvui, true)
	eq(ns.Skin:IsAvailable(), true)
	eq(ns.Skin:IsEnabled(), true)
end)

test("frames created before ElvUI is set up are skinned afterwards", function()
	slash("compact")
	assert(DBMJournalCompactFrame:IsShown())
	eq(#elvui.calls, 0, "nothing may reach ElvUI before it is initialised")

	elvui.initialize()
	stub.fire("PLAYER_ENTERING_WORLD")
	local window = callFor(DBMJournalCompactFrame)
	eq(window and window[1], "window")
	eq(window[3], "Transparent")
	eq(callFor(DBMJournalCompactFrameClose)[1], "close")
	eq(#elvui.calls, 2)
	DBMJournalCompactFrame:Hide()
end)

test("the journal window and all its template widgets are skinned once", function()
	slash("")
	assert(DBMJournalFrame:IsShown())
	eq(callFor(DBMJournalFrame)[1], "window")
	eq(callFor(DBMJournalFrame)[3], "Transparent")
	eq(callFor(DBMJournalFrameClose)[1], "close")
	local dropdown = callFor(DBMJournalRaidDropDown)
	eq(dropdown[1], "dropdown")
	eq(dropdown[3], DBMJournalRaidDropDown:GetWidth(), "the drop-down keeps its width")
	eq(callFor(ns.Main.sizeCheck)[1], "check")
	eq(callFor(ns.Main.heroicCheck)[1], "check")
	eq(callFor(ns.Main.scroll.bar)[1], "scrollbar")

	-- Walk every boss and tab so that pooled buttons get created, then check
	-- that nothing made from a Blizzard template was left out.
	for _, raid in ipairs(ns.raids) do
		for _, boss in ipairs(raid.data.bosses) do
			ns.Main:Select(ns.byKey[boss.key])
			for _, button in pairs(ns.Main.tabButtons) do
				button:Click()
			end
		end
	end
	local kinds = { Button = "button", Check = "check", Scroll = "scrollbar" }
	local seen = 0
	for _, frame in ipairs(stub.frames) do
		local kind = frame.__name and frame.__name:match("^DBMJournal(%a+)%d+$")
		if kind then
			local object = kind == "Scroll" and _G[frame.__name .. "ScrollBar"] or frame
			local call = callFor(object)
			assert(call, frame.__name .. " was not skinned")
			eq(call[1], kinds[kind], frame.__name)
			seen = seen + 1
		end
	end
	assert(seen >= 3, "two check buttons and the scroll area at least")
	DBMJournalFrame:Hide()
end)

test("a failing ElvUI call is reported once and does not break the journal", function()
	local before, calls = #stub.chat, #elvui.calls
	elvui.fail = "button"
	local first = ns.UI.Button(UIParent, "One")
	local second = ns.UI.Button(UIParent, "Two")
	elvui.fail = nil
	assert(first and second, "the buttons exist without the skin")
	eq(#elvui.calls, calls)
	eq(#stub.chat - before, 1, "one message")
	assert(stub.chat[#stub.chat]:find("fake ElvUI failure in button", 1, true), stub.chat[#stub.chat])
end)

test("options panel and slash command switch the option", function()
	slash("options")
	local checks = {}
	for _, widget in ipairs(stub.gui.widgets) do
		if widget.__type == "CheckButton" then
			tinsert(checks, widget)
		end
	end
	eq(#checks, 7, "one more check box than without ElvUI")
	local check = checks[4] -- after focus mode, arrows and "measure timers"
	check.__scripts.OnShow(check)
	eq(check:GetChecked(), 1)
	check:Click()
	eq(ns.db.elvui, false)
	check:Click()
	eq(ns.db.elvui, true)

	local before = #stub.chat
	slash("skin off")
	eq(ns.db.elvui, false)
	assert(stub.chat[#stub.chat]:find(L.SKIN_OFF, 1, true))
	slash("skin")
	eq(ns.db.elvui, true)
	assert(stub.chat[#stub.chat]:find(L.SKIN_ON, 1, true))
	eq(#stub.chat - before, 2)
end)

test("with the option off nothing is handed to ElvUI", function()
	ns.db.elvui = false
	local calls = #elvui.calls
	ns.UI.Button(UIParent, "Plain")
	ns.UI.CheckButton(UIParent, "Plain", function() end)
	eq(#elvui.calls, calls)
	eq(ns.Skin:IsEnabled(), false)
	ns.db.elvui = true
end)

test("an unknown kind is a programming error", function()
	local ok, message = pcall(ns.Skin.Apply, ns.Skin, "slider", DBMJournalFrame)
	eq(ok, false)
	assert(message:find("unknown skin kind slider", 1, true), message)
end)

test("an ElvUI without the Skins module switches the skin off quietly", function()
	-- A fresh copy of the module: its state is local to the file.
	local other = { L = L, db = { elvui = true }, Print = function()
		error("nothing to report")
	end }
	assert(loadfile(root .. "/DBM-Journal/UI/Skin.lua"))("DBM-Journal", other)
	elvui.noSkins = true
	local calls = #elvui.calls
	eq(other.Skin:IsEnabled(), true)
	other.Skin:Apply("button", CreateFrame("Button", "DBMJournalSkinTestButton", UIParent, "UIPanelButtonTemplate"))
	eq(#elvui.calls, calls)
	eq(other.Skin:IsEnabled(), false)
	elvui.noSkins = nil
	other.Skin:Apply("button", DBMJournalSkinTestButton)
	eq(#elvui.calls, calls, "it stays off for the session")
end)

io.write(("%d passed, %d failed (ElvUI skin)\n"):format(passed, failed))
os.exit(failed == 0 and 0 or 1)
