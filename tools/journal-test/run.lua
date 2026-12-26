-- Headless tests for DBM-Journal. Run from the repository root:
--
--     lua5.1 tools/journal-test/run.lua
--
-- Loads the addon against the strict 3.3.5a stub in wow_stub.lua and drives
-- it with the events the client and DBM would send.

local here = arg[0]:match("^(.*)/[^/]*$") or "."
local root = here .. "/../.."
local stub = dofile(here .. "/wow_stub.lua")
local env = stub.env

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

local ns = stub.loadAddon(root .. "/DBM-Journal", "DBM-Journal")
local L = ns.L

-- From here on a missing localization key is an error instead of a fallback.
setmetatable(L, {
	__index = function(_, key)
		error("missing localization key " .. tostring(key), 2)
	end,
})

local function target(npcId, dead)
	env.units.target = npcId and { guid = stub.guid(npcId), dead = dead } or nil
	stub.fire("PLAYER_TARGET_CHANGED")
end
local function combat(on)
	env.combat = on
	stub.fire(on and "PLAYER_REGEN_DISABLED" or "PLAYER_REGEN_ENABLED")
end
local function enterRaid(zone, difficulty)
	env.zone, env.instanceType, env.difficulty = zone, "raid", difficulty
	stub.fire("ZONE_CHANGED_NEW_AREA")
end
local function leaveRaid()
	env.zone, env.instanceType = "Dalaran", "none"
	stub.fire("ZONE_CHANGED_NEW_AREA")
end
local function slash(text)
	SlashCmdList["DBMJOURNAL"](text)
end
local function resetCompact()
	target(nil)
	combat(false)
	if ns.Compact.frame then
		ns.Compact.frame:Hide()
	end
	for _, raid in ipairs(ns.raids) do
		for _, boss in ipairs(raid.data.bosses) do
			ns.Compact:OnEncounterEnd(ns.byKey[boss.key])
		end
	end
	ns.db.compact.enabled, ns.db.compact.onTarget, ns.db.compact.onPull = true, true, true
	ns.db.compact.combat = "shrink"
end

local LICH_KING, MARROWGAR, GORMOK = 36597, 36612, 34796

---------------------------------------------------------------------------

test("saved variables get defaults and survive a reload", function()
	eq(type(DBMJ_DB), "table")
	eq(DBMJ_DB.role, "auto")
	eq(DBMJ_DB.compact.combat, "shrink")
	eq(stub.savedVariables[1], "DBMJ_DB")
	DBMJ_DB.main.scale = 0.8
	DBMJ_DB.compact.max = nil
	ns:InitDB()
	eq(DBMJ_DB.main.scale, 0.8, "existing value")
	eq(DBMJ_DB.compact.max, 5, "missing value")
	DBMJ_DB.main.scale = 1
end)

test("data index covers both raids", function()
	eq(#ns.raids, 2)
	eq(ns.raids[1].key, "IcecrownCitadel", "newest raid first")
	eq(#ns:GetRaid("IcecrownCitadel").bosses, 12)
	eq(#ns:GetRaid("TrialOfTheCrusader").bosses, 5)
	eq(ns.byNpc[LICH_KING].boss.key, "LichKing")
	eq(ns.byNpc[GORMOK].raid, "TrialOfTheCrusader")
	eq(ns.byNpc[34797].boss.key, "NorthrendBeasts", "Icehowl belongs to the beasts")
end)

test("data is complete and consistent", function()
	local roles = { tank = true, healer = true, melee = true, ranged = true }
	for _, raid in ipairs(ns.raids) do
		for index, boss in ipairs(raid.data.bosses) do
			local where = raid.key .. "/" .. tostring(boss.key)
			eq(boss.order, index, where .. " order")
			assert(type(boss.npcId) == "number", where .. " npcId")
			assert(boss.summary and #boss.summary > 20, where .. " summary")
			assert(#boss.phases > 0, where .. " phases")
			for _, key in ipairs({ "general", "tank", "healer", "melee", "ranged" }) do
				assert(boss.strategy[key] and boss.strategy[key] ~= "", where .. " strategy." .. key)
			end
			local important = 0
			for _, phase in ipairs(boss.phases) do
				assert(phase.name and #phase.abilities > 0, where .. " phase")
				for _, ability in ipairs(phase.abilities) do
					local label = where .. "/" .. tostring(ability.spellId or ability.name)
					assert(ability.spellId or (ability.name and ability.icon), label .. " needs a spell or a name with icon")
					assert(ability.text and ability.text ~= "", label .. " text")
					for _, role in ipairs(ability.roles) do
						assert(roles[role], label .. " role " .. tostring(role))
					end
					if ability.spellIds then
						eq(#ability.spellIds, 4, label .. " spell variants")
					end
					if ability.timer then
						assert(ability.timer.source, label .. " timer source")
						assert(ability.timer.first or ability.timer.cd, label .. " timer values")
					end
					if ability.arrow then
						assert(ability.arrow.mode == "to" or ability.arrow.mode == "away", label .. " arrow mode")
					end
					if ability.important then
						important = important + 1
					end
				end
			end
			assert(important >= 3, where .. " has fewer than three important abilities")
		end
	end
end)

test("every boss gives each role something for the compact panel", function()
	for _, raid in ipairs(ns.raids) do
		for _, boss in ipairs(raid.data.bosses) do
			for _, role in ipairs(ns.ROLES) do
				for _, size in ipairs({ 10, 25 }) do
					local list = ns:GetImportantAbilities(boss, role, size, false, 5)
					assert(#list >= 1 and #list <= 5, boss.key .. " " .. role .. " " .. size .. ": " .. #list)
				end
			end
		end
	end
end)

test("role detection", function()
	local function detect(class, talents, libRole, buffs)
		env.class, env.talents, env.libRole, env.buffs = class, talents, libRole, buffs or {}
		stub.fire("PLAYER_TALENT_UPDATE")
		return (ns:GetRole())
	end
	eq(detect("PALADIN", { 0, 5, 66 }), "melee", "retribution")
	eq(detect("PALADIN", { 0, 60, 11 }), "tank", "protection")
	eq(detect("PALADIN", { 51, 20, 0 }), "healer", "holy")
	eq(detect("DRUID", { 0, 55, 16 }, "tank"), "tank", "bear by talents")
	eq(detect("DRUID", { 0, 55, 16 }, "melee"), "melee", "cat by talents")
	eq(detect("DRUID", { 0, 55, 16 }, nil, { [9634] = true }), "tank", "bear by form")
	eq(detect("DRUID", { 0, 55, 16 }, nil), "melee", "feral without form")
	eq(detect("DRUID", { 58, 0, 13 }), "ranged", "balance")
	eq(detect("DRUID", { 14, 0, 57 }), "healer", "restoration")
	eq(detect("DEATHKNIGHT", { 53, 8, 10 }, "tank"), "tank", "blood tank")
	eq(detect("DEATHKNIGHT", { 0, 17, 54 }, "melee"), "melee", "unholy")
	eq(detect("DEATHKNIGHT", { 0, 17, 54 }, nil, { [48263] = true }), "tank", "frost presence")
	eq(detect("HUNTER", { 7, 57, 7 }), "ranged")
	eq(detect("SHAMAN", { 0, 55, 16 }), "melee", "enhancement")

	-- The talent library can answer after the client's own talent event.
	eq(detect("DRUID", { 0, 55, 16 }, nil), "melee")
	env.libRole = "tank"
	stub.talentCallback("LibGroupTalents_Update", "0x1", "player")
	eq((ns:GetRole()), "tank", "late answer of the talent library")

	local _, isAuto = ns:GetRole()
	eq(isAuto, true)
	slash("role healer")
	local role, auto = ns:GetRole()
	eq(role, "healer")
	eq(auto, false)
	slash("role nonsense")
	eq((ns:GetRole()), "healer", "invalid role is ignored")
	slash("role auto")
	env.class, env.talents, env.libRole, env.buffs = "DRUID", { 0, 55, 16 }, "tank", {}
	stub.fire("PLAYER_TALENT_UPDATE")
	eq((ns:GetRole()), "tank")
end)

test("difficulty follows the instance, else the saved choice", function()
	ns.db.main.size, ns.db.main.heroic = 25, true
	local _, _, key, fromInstance = ns:GetDifficulty()
	eq(key, "25H")
	eq(fromInstance, false)
	enterRaid("Icecrown Citadel", "heroic10")
	local size, heroic
	size, heroic, key, fromInstance = ns:GetDifficulty()
	eq(size, 10)
	eq(heroic, true)
	eq(key, "10H")
	eq(fromInstance, true)
	eq(ns:GetCurrentRaidKey(), "IcecrownCitadel")
	leaveRaid()
	ns.db.main.size, ns.db.main.heroic = 10, false
	eq(select(3, ns:GetDifficulty()), "10N")
end)

test("timer formatting", function()
	eq(ns:FormatRange({ min = 10, max = 15 }, "10N"), "10-15")
	eq(ns:FormatRange({ min = 32.5, max = 32.5 }, "10N"), "32.5")
	eq(ns:FormatRange({ min = 45, max = 60, byDifficulty = { ["10H"] = { min = 45, max = 45 } } }, "10H"), "45")
	eq(ns:FormatRange(nil, "10N"), nil)
	eq(ns:FormatTimer({ first = { min = 10, max = 15 }, cd = { min = 20, max = 20 } }, "10N"), "first 10-15 s, then every 20 s")
end)

test("the journal window opens, renders every boss on every tab and closes", function()
	slash("")
	local frame = DBMJournalFrame
	assert(frame and frame:IsShown(), "window is open")
	eq(UISpecialFrames[1], "DBMJournalFrame", "closes with Escape")
	local renders = 0
	for _, raid in ipairs(ns.raids) do
		for _, boss in ipairs(raid.data.bosses) do
			ns.Main:Select(ns.byKey[boss.key])
			eq(ns.Main:GetSelection().boss, boss)
			eq(ns.Main.bossTitle:GetText(), boss.name)
			for _, tab in ipairs({ "overview", "abilities", "strategy", "timers", "group" }) do
				for _, filter in ipairs({ "mine", "all", "tank", "healer", "melee", "ranged" }) do
					for _, size in ipairs({ 10, 25 }) do
						for _, heroic in ipairs({ false, true }) do
							local db = ns.db.main
							db.tab, db.roleFilter, db.size, db.heroic = tab, filter, size, heroic
							ns.Main:Update()
							assert(ns.Main.content:GetHeight() > 20, boss.key .. " " .. tab .. " rendered nothing")
							renders = renders + 1
						end
					end
				end
			end
		end
	end
	eq(renders, 17 * 5 * 6 * 2 * 2)
	slash("")
	assert(not frame:IsShown(), "window is closed")
end)

test("window controls change the view", function()
	ns.db.main.tab, ns.db.main.roleFilter, ns.db.main.size, ns.db.main.heroic = "overview", "mine", 10, false
	ns.Main.lastBoss = nil
	ns.Main:Open(ns.byNpc[MARROWGAR])
	ns.Main:Select(ns.byNpc[MARROWGAR])
	ns.Main.tabButtons.abilities:Click()
	eq(ns.db.main.tab, "abilities")
	assert(ns.Main.filterBar:IsShown(), "filter bar on the abilities tab")
	ns.Main.filterButtons.healer:Click()
	eq(ns.db.main.roleFilter, "healer")
	ns.Main.tabButtons.timers:Click()
	assert(not ns.Main.filterBar:IsShown(), "no filter bar on the timers tab")

	ns.Main.heroicCheck:Click()
	eq(ns.db.main.heroic, true)
	ns.Main.sizeCheck:Click()
	eq(ns.db.main.size, 25)
	enterRaid("Icecrown Citadel", "normal10")
	assert(not ns.Main.heroicCheck:IsEnabled(), "difficulty is locked inside the raid")
	eq(ns.Main.heroicCheck:GetChecked(), nil, "shows the raid's difficulty")
	leaveRaid()
	assert(ns.Main.heroicCheck:IsEnabled(), "difficulty is free outside")
	ns.db.main.size, ns.db.main.heroic = 10, false

	-- Raid drop-down
	local buttons = stub.openDropDown(ns.Main.raidDropDown)
	eq(#buttons, 2)
	eq(buttons[1].text, "Icecrown Citadel")
	eq(buttons[1].checked, true)
	buttons[2].func()
	eq(ns.Main:GetSelection().raid, "TrialOfTheCrusader")
	eq(ns.Main:GetSelection().boss.key, "NorthrendBeasts")
	buttons[1].func()
	eq(ns.Main:GetSelection().boss.key, "LordMarrowgar", "returns to the boss that was open")

	-- Boss list
	ns.Main.bossButtons[12]:Click()
	eq(ns.Main:GetSelection().boss.key, "LichKing")
	ns.Main.frame:Hide()
end)

-- Text of every visible text block in the journal's scroll area, in order.
local function renderedText()
	local pool = ns.Main.layout.pools.text
	local lines = {}
	for i = 1, pool and pool.used or 0 do
		tinsert(lines, pool.items[i]:GetText())
	end
	return table.concat(lines, "\n")
end

test("the group tab shows the boss notes and the suggested group", function()
	ns.db.main.tab = "overview"
	ns.Main:Open(ns.byNpc[MARROWGAR])
	ns.Main:Select(ns.byNpc[MARROWGAR])
	ns.Main.tabButtons.group:Click()
	eq(ns.db.main.tab, "group")
	assert(not ns.Main.filterBar:IsShown(), "no role filter on the group tab")
	local raid = ns:GetRaid("IcecrownCitadel")
	assert(raid.group and #raid.group.slots == raid.group.base, "ICC has one slot per player of the core group")
	local text = renderedText()
	for _, entry in ipairs(raid.group.sizes) do
		assert(text:find(L.GROUP_SIZE_MORE:format(entry.size), 1, true), "shows the additions for " .. entry.size)
	end
	local firstNote = ns.byNpc[MARROWGAR].boss.group.all:match("^[^\n]+")
	assert(text:find(firstNote, 1, true), "shows the boss's shared notes")
	assert(text:find(L.GROUP_BOSS, 1, true) < text:find(L.GROUP_SETUP, 1, true), "boss notes come first")
	ns.Main.frame:Hide()

	-- Trial of the Crusader has no group data yet.
	ns.Main:Open(ns.byNpc[GORMOK])
	ns.Main:Select(ns.byNpc[GORMOK])
	eq(renderedText(), "|cff999999" .. L.GROUP_NONE .. "|r")
	ns.db.main.tab = "overview"
	ns.Main.frame:Hide()
end)

test("the group follows the player's role", function()
	local raid = ns:GetRaid("IcecrownCitadel")
	local saved = ns.db.role
	for _, role in ipairs(ns.ROLES) do
		local slots = ns:GetGroupSlots(raid.group, role)
		local mine = {}
		for index, slot in ipairs(slots) do
			assert(slot.text and slot.text ~= "", role .. ": slot " .. index .. " has a text")
			if slot.mine then
				tinsert(mine, slot)
			end
		end
		eq(#mine, 1, role .. ": exactly one slot is the player's")
		eq(mine[1].role, role, role .. ": the player's slot matches the role")
	end
	-- Bot texts can be written per player role, with a default for the others.
	local custom = { slots = { { id = "a", role = "tank", name = "T", bot = { default = "any", melee = "for melee" } } } }
	eq(ns:GetGroupSlots(custom, "melee")[1].text, "for melee")
	eq(ns:GetGroupSlots(custom, "ranged")[1].text, "any")
	-- A tank takes the first tank slot; the second stays a bot.
	local asTank = ns:GetGroupSlots(raid.group, "tank")
	assert(asTank[1].mine and not asTank[2].mine, "tank player is the main tank")

	-- The rendered tab: role notes for the chosen role only, and a role change re-renders it.
	ns.db.main.tab = "group"
	ns.Main:Open(ns.byNpc[MARROWGAR])
	ns.Main:Select(ns.byNpc[LICH_KING])
	ns:SetRole("melee")
	local lk = ns.byNpc[LICH_KING].boss.group
	local text = renderedText()
	assert(text:find(L.GROUP_FOR_YOU:format(L.ROLE_melee), 1, true), "melee notes are shown")
	assert(text:find(lk.melee:match("^[^\n]+"), 1, true), "melee note text")
	assert(not text:find(lk.ranged:match("^[^\n]+"), 1, true), "no ranged notes for a melee player")
	assert(text:find("|cff40ff40" .. raid.group.slots[4].name, 1, true), "the melee slot is marked as the player's")
	ns:SetRole("ranged")
	text = renderedText()
	assert(text:find(lk.ranged:match("^[^\n]+"), 1, true), "role change shows the ranged notes")
	assert(text:find("|cff40ff40" .. raid.group.slots[5].name, 1, true), "and marks the ranged slot")
	ns:SetRole(saved)
	ns.db.main.tab = "overview"
	ns.Main.frame:Hide()
end)

test("bosses swap core slots for their fight", function()
	local raid = ns:GetRaid("IcecrownCitadel")
	local function slotNames(boss, role, size)
		local names = {}
		for _, slot in ipairs(ns:GetGroupSlots(raid.group, role, ns.byKey[boss].boss.group, size)) do
			tinsert(names, (slot.swapped and "*" or "") .. slot.name .. (slot.mine and "!" or ""))
		end
		return table.concat(names, " | ")
	end
	local damage, healer2 = raid.group.swaps.damage.name, raid.group.swaps.healer2.name
	-- The first four bosses need one tank on 10-player only.
	for _, boss in ipairs({ "LordMarrowgar", "Deathwhisper", "GunshipBattle", "Deathbringer" }) do
		local ten, twentyFive = slotNames(boss, "melee", 10), slotNames(boss, "melee", 25)
		assert(ten:find("*" .. damage, 1, true), boss .. ": extra damage instead of the second tank on 10-player")
		assert(not twentyFive:find(damage, 1, true), boss .. ": two tanks on 25-player")
		assert(ten:find(raid.group.slots[4].name .. "!", 1, true), boss .. ": the melee player keeps the melee slot")
	end
	-- Valithria: a second healer on every size; a healer player is the first healer.
	for _, size in ipairs({ 10, 25 }) do
		local names = slotNames("Valithria", "healer", size)
		assert(names:find("*" .. healer2, 1, true), "Valithria: second healer on " .. size)
		assert(names:find(raid.group.slots[3].name .. "!", 1, true), "Valithria: the healer player is the first healer")
		assert(not names:find(healer2 .. "!", 1, true), "Valithria: the second healer is a bot")
	end
	-- Bosses without a setup keep the core group.
	eq(slotNames("Rotface", "melee", 10), slotNames("Rotface", "melee", 25))
	assert(not slotNames("Rotface", "melee", 10):find("*", 1, true), "Rotface keeps both tanks")
	-- Valithria replaces what a 6th and 7th player add.
	ns.db.main.tab = "group"
	ns.db.main.size = 10
	ns.Main:Open(ns.byKey.Valithria)
	ns.Main:Select(ns.byKey.Valithria)
	local text = renderedText()
	local vdw = ns.byKey.Valithria.boss.group
	assert(text:find(vdw.sizes[1].lines, 1, true), "Valithria's own 6th player")
	assert(not text:find(raid.group.sizes[1].lines, 1, true), "not the raid's 6th player")
	ns.db.main.tab = "overview"
	ns.Main.frame:Hide()
end)

test("heroic-only and size-only abilities follow the difficulty", function()
	local heroicOnly, sized = 0, 0
	for _, raid in ipairs(ns.raids) do
		for _, boss in ipairs(raid.data.bosses) do
			for _, phase in ipairs(boss.phases) do
				for _, ability in ipairs(phase.abilities) do
					if ability.heroicOnly then
						heroicOnly = heroicOnly + 1
						eq(ns:IsAbilityActive(ability, 10, false), false)
						eq(ns:IsAbilityActive(ability, ability.size or 10, true), true)
					end
					if ability.size then
						sized = sized + 1
						eq(ns:IsAbilityActive(ability, ability.size == 25 and 10 or 25, true), false)
					end
				end
			end
		end
	end
	assert(heroicOnly > 0 and sized > 0, "data has both kinds")
end)

test("opening follows the target and the raid zone", function()
	ns.Main:Select(ns.byNpc[MARROWGAR])
	target(GORMOK)
	slash("")
	eq(ns.Main:GetSelection().boss.key, "NorthrendBeasts", "targeted boss")
	slash("")
	target(nil)
	enterRaid("Icecrown Citadel", "normal25")
	slash("")
	eq(ns.Main:GetSelection().raid, "IcecrownCitadel", "raid the player is in")
	ns.Main:Select(ns.byKey["Festergut"])
	slash("")
	slash("")
	eq(ns.Main:GetSelection().boss.key, "Festergut", "selection is kept while staying in the raid")
	slash("")
	leaveRaid()
end)

test("scale and position", function()
	slash("scale 0.8")
	eq(ns.db.main.scale, 0.8)
	eq(DBMJournalFrame:GetScale(), 0.8)
	slash("scale 9")
	eq(ns.db.main.scale, 1.5, "clamped")
	slash("reset")
	eq(ns.db.main.scale, 1)
	eq(ns.db.main.x, nil)
	eq(DBMJournalFrame:GetScale(), 1)
end)

test("ability tooltips and chat links", function()
	local ability = ns.byNpc[MARROWGAR].boss.phases[1].abilities[1]
	local owner = CreateFrame("Frame")
	ns.UI.ShowAbilityTooltip(owner, ability, "25H")
	assert(GameTooltip:IsShown())
	eq(GameTooltip.__lines[1], "spell:" .. ns:GetAbilitySpell(ability, "25H"))
	env.shift = true
	ns.UI.LinkAbility(ability, "10N")
	eq(#stub.links, 1)
	env.shift = false
	ns.UI.LinkAbility(ability, "10N")
	eq(#stub.links, 1, "no link without shift")
	GameTooltip:Hide()
end)

test("compact panel opens on target and leaves with it", function()
	resetCompact()
	target(LICH_KING)
	local frame = DBMJournalCompactFrame
	assert(frame and frame:IsShown(), "opened on target")
	eq(ns.Compact.title.text:GetText(), "The Lich King")
	eq(ns.Compact.shrunk, false)
	assert(ns.Compact.summary:IsShown(), "summary is visible")
	local rows = 0
	for _, row in ipairs(ns.Compact.rows) do
		if row:IsShown() then
			rows = rows + 1
			assert(row.ability.important, "only important abilities")
			assert(ns:IsAbilityForRole(row.ability, "tank"), "only abilities for my role")
		end
	end
	assert(rows >= 3 and rows <= 5, "3 to 5 rows, got " .. rows)
	target(nil)
	assert(not frame:IsShown(), "closed when the target is dropped")

	target(LICH_KING, true)
	assert(not frame:IsShown(), "a dead boss does not open it")
	env.units.target = { guid = "0x0000000000ABCDEF", player = true }
	stub.fire("PLAYER_TARGET_CHANGED")
	assert(not frame:IsShown(), "a player does not open it")
end)

test("compact panel shrinks in combat and closes after the fight", function()
	resetCompact()
	target(MARROWGAR)
	local frame = DBMJournalCompactFrame
	combat(true)
	stub.dbmEvent("DBM_Pull", { id = "LordMarrowgar" }, 0)
	assert(frame:IsShown())
	eq(ns.Compact.shrunk, true)
	assert(not ns.Compact.summary:IsShown(), "summary hidden while shrunk")
	local tall = frame:GetHeight()
	target(nil)
	assert(frame:IsShown(), "stays during the fight without a target")
	combat(false)
	eq(ns.Compact.shrunk, false)
	assert(frame:GetHeight() > tall, "full size again")
	stub.dbmEvent("DBM_Kill", { id = "LordMarrowgar" })
	assert(not frame:IsShown(), "closed after the kill")
end)

test("compact panel opens on a pull without a target", function()
	resetCompact()
	combat(true)
	stub.dbmEvent("DBM_Pull", { id = "Festergut" }, 0)
	assert(DBMJournalCompactFrame:IsShown())
	eq(ns.Compact.entry.boss.key, "Festergut")
	eq(ns.Compact.shrunk, true)
	stub.dbmEvent("DBM_Wipe", { id = "Festergut" })
	assert(not DBMJournalCompactFrame:IsShown())
	combat(false)

	-- Boss frames (only some scripts send them)
	env.units.boss1 = { guid = stub.guid(37955) } -- Blood-Queen Lana'thel
	stub.fire("INSTANCE_ENCOUNTER_ENGAGE_UNIT")
	eq(ns.Compact.entry.boss.key, "Lanathel")
	env.units.boss1 = nil
	stub.dbmEvent("DBM_Pull", { id = "SomeOtherMod" }, 0) -- unknown mods are ignored
end)

test("compact panel options", function()
	resetCompact()
	local frame = DBMJournalCompactFrame

	ns.db.compact.combat = "hide"
	target(MARROWGAR)
	assert(frame:IsShown())
	combat(true)
	assert(not frame:IsShown(), "hidden in combat")
	stub.dbmEvent("DBM_Pull", { id = "LordMarrowgar" }, 0)
	assert(not frame:IsShown(), "stays hidden at the pull")
	stub.dbmEvent("DBM_Wipe", { id = "LordMarrowgar" })

	resetCompact()
	ns.db.compact.combat = "show"
	target(MARROWGAR)
	combat(true)
	assert(frame:IsShown())
	eq(ns.Compact.shrunk, false, "kept as it is")

	resetCompact()
	ns.db.compact.onTarget = false
	target(MARROWGAR)
	assert(not frame:IsShown(), "target trigger off")
	stub.dbmEvent("DBM_Pull", { id = "LordMarrowgar" }, 0)
	assert(frame:IsShown(), "pull trigger still on")
	stub.dbmEvent("DBM_Wipe", { id = "LordMarrowgar" })

	resetCompact()
	ns.db.compact.onPull = false
	stub.dbmEvent("DBM_Pull", { id = "LordMarrowgar" }, 0)
	assert(not frame:IsShown(), "pull trigger off")

	resetCompact()
	ns.db.compact.enabled = false
	target(MARROWGAR)
	assert(not frame:IsShown(), "automatic panel off")
	slash("compact")
	assert(frame:IsShown(), "manual panel ignores the automatic options")
	combat(true)
	assert(frame:IsShown() and not ns.Compact.shrunk, "manual panel is left alone in combat")
	combat(false)
	target(nil)
	assert(frame:IsShown(), "manual panel stays")
end)

test("a closed compact panel stays closed until the fight is over", function()
	resetCompact()
	target(MARROWGAR)
	DBMJournalCompactFrameClose:Click()
	assert(not DBMJournalCompactFrame:IsShown())
	target(nil)
	target(MARROWGAR)
	assert(not DBMJournalCompactFrame:IsShown(), "not reopened by targeting again")
	stub.dbmEvent("DBM_Pull", { id = "LordMarrowgar" }, 0)
	assert(not DBMJournalCompactFrame:IsShown(), "not reopened by the pull")
	stub.dbmEvent("DBM_Wipe", { id = "LordMarrowgar" })
	target(nil)
	target(MARROWGAR)
	assert(DBMJournalCompactFrame:IsShown(), "back after the fight ended")
	-- The title opens the journal on that boss.
	ns.Main:Select(ns.byKey["Festergut"])
	ns.Compact.title:Click()
	assert(DBMJournalFrame:IsShown())
	eq(ns.Main:GetSelection().boss.key, "LordMarrowgar")
	DBMJournalFrame:Hide()
end)

test("compact panel follows role changes", function()
	resetCompact()
	target(LICH_KING)
	local function names()
		local list = {}
		for _, row in ipairs(ns.Compact.rows) do
			if row:IsShown() then
				tinsert(list, row.name:GetText())
			end
		end
		return table.concat(list, "|")
	end
	local tank = names()
	slash("role healer")
	local healer = names()
	assert(tank ~= healer, "tank and healer see different abilities")
	slash("role auto")
	eq(names(), tank)
end)

test("timers are measured from the combat log", function()
	resetCompact()
	ns.db.observe = true
	ns.db.observed = {}
	enterRaid("Icecrown Citadel", "normal25")
	local boss = ns.byKey["LordMarrowgar"].boss
	local ability
	for _, candidate in ipairs(boss.phases[1].abilities) do
		if candidate.timer and candidate.timer.cd and candidate.spellIds then
			ability = candidate
			break
		end
	end
	assert(ability, "Marrowgar has a repeating ability with difficulty variants")
	local spellId = ns:GetAbilitySpell(ability, "25N")
	local source = stub.guid(MARROWGAR)
	-- 3.3.5a order: timestamp, event, sourceGUID, sourceName, sourceFlags, destGUID, destName, destFlags, spellId
	local function cast(event, id, flags)
		stub.fire("COMBAT_LOG_EVENT_UNFILTERED", env.now, event, source, "Lord Marrowgar", flags or 0xa48, nil, nil, 0, id, "Spell", 1)
	end

	cast("SPELL_CAST_START", spellId)
	eq(ns.Observed:Get("LordMarrowgar", "25N", ability.spellId), nil, "nothing is recorded outside an encounter")

	env.now = 2000
	stub.dbmEvent("DBM_Pull", { id = "LordMarrowgar" }, 0)
	assert(ns.Observed:IsActive())
	env.now = 2012
	cast("SPELL_CAST_START", spellId)
	env.now = 2013
	cast("SPELL_CAST_SUCCESS", spellId) -- same cast, inside the window
	cast("SPELL_DAMAGE", spellId) -- not a cast event
	cast("SPELL_CAST_SUCCESS", spellId, 0x511) -- a player's spell
	cast("SPELL_CAST_SUCCESS", 1) -- unrelated spell
	env.now = 2030
	cast("SPELL_CAST_START", spellId)
	env.now = 2050
	cast("SPELL_CAST_START", spellId)
	stub.dbmEvent("DBM_Wipe", { id = "LordMarrowgar" })
	assert(not ns.Observed:IsActive())

	local seen = ns.Observed:Get("LordMarrowgar", "25N", ability.spellId)
	eq(seen.first.n, 1)
	eq(seen.first.median, 12)
	eq(seen.gaps.n, 2)
	eq(seen.gaps.min, 18)
	eq(seen.gaps.max, 20)
	eq(ns.Observed:Format("LordMarrowgar", "25N", ability), "12.0 / 18.0-20.0 (2)")
	eq(ns.Observed:Format("LordMarrowgar", "10N", ability), nil, "kept per difficulty")

	-- A second pull adds to the same record.
	env.now = 3000
	stub.dbmEvent("DBM_Pull", { id = "LordMarrowgar" }, 0)
	env.now = 3014
	cast("SPELL_CAST_START", spellId)
	stub.dbmEvent("DBM_Kill", { id = "LordMarrowgar" })
	seen = ns.Observed:Get("LordMarrowgar", "25N", ability.spellId)
	eq(seen.first.n, 2)
	eq(seen.first.median, 13)

	-- Calibrated values from the data file win.
	local calibrated = {
		spellId = ability.spellId,
		timer = { observed = { ["25N"] = { pulls = 3, first = { min = 11, median = 11.5, max = 12, n = 3 }, cd = { min = 18, median = 19, max = 21, n = 7 } } } },
	}
	eq(ns.Observed:Format("LordMarrowgar", "25N", calibrated), "11.5 / 18.0-21.0 (calibrated)")
	-- ... only for the difficulty they were measured on; elsewhere the live values stay.
	eq(ns.Observed:Format("LordMarrowgar", "10N", calibrated), nil)
	calibrated.timer.observed["25N"].cd = { min = 20, median = 20, max = 20.02, n = 2 }
	calibrated.timer.observed["25N"].first = nil
	eq(ns.Observed:Format("LordMarrowgar", "25N", calibrated), "20.0 (calibrated)")

	-- The timers tab shows them and can forget them.
	ns.db.main.tab = "timers"
	ns.Main:Open(ns.byKey["LordMarrowgar"])
	local found
	for _, row in ipairs(ns.Main.layout.pools.timer.items) do
		if row:IsShown() and row.ability == ability then
			found = row.seen:GetText()
		end
	end
	eq(found, "13.0 / 18.0-20.0 (2)")
	local button = ns.Main.layout.pools.button.items[1]
	assert(button:IsShown(), "reset button is offered")
	button:Click()
	eq(ns.Observed:Get("LordMarrowgar", "25N", ability.spellId), nil)
	ns.Main.frame:Hide()

	ns.db.observe = false
	stub.dbmEvent("DBM_Pull", { id = "LordMarrowgar" }, 0)
	assert(not ns.Observed:IsActive(), "measuring can be switched off")
	stub.dbmEvent("DBM_Wipe", { id = "LordMarrowgar" })
	ns.db.observe = true
	leaveRaid()
end)

-- A boss module as DBM builds it, reduced to what Focus mode reads.
local function fakeMod(name, objects)
	local mod = { id = name, Options = {}, timers = {}, announces = {}, specwarns = {} }
	for _, object in ipairs(objects) do
		tinsert(mod[object.list], { option = object.option, spellId = object.spellId, type = object.type })
		if mod.Options[object.option] == nil then
			mod.Options[object.option] = object.value == nil or object.value
		end
	end
	stub.mods[name] = mod
	return mod
end

-- First ability of a boss that fits the predicate.
local function findAbility(boss, predicate)
	for _, phase in ipairs(boss.phases) do
		for _, ability in ipairs(phase.abilities) do
			if ability.spellId and predicate(ability) then
				return ability
			end
		end
	end
	error("no such ability for " .. boss.key)
end

test("focus mode switches DBM options off and puts them back", function()
	ns.db.role = "tank"
	local boss = ns.byKey["Festergut"].boss
	local forTank = findAbility(boss, function(a) return a.important and ns:IsAbilityForRole(a, "tank") end)
	local notForTank = findAbility(boss, function(a) return a.important and not ns:IsAbilityForRole(a, "tank") end)
	local minor = findAbility(boss, function(a) return not a.important and ns:IsAbilityForRole(a, "tank") end)
	local variant = findAbility(boss, function(a) return not a.important and a.spellIds end)
	env.spellNames[999001] = GetSpellInfo(notForTank.spellId) -- another id with the same name
	local mod = fakeMod("Festergut", {
		{ list = "timers", option = "TimerWanted", spellId = forTank.spellId, type = "cd" },
		{ list = "announces", option = "WarnOtherRole", spellId = notForTank.spellId, type = "spell" },
		{ list = "specwarns", option = "SpecWarnByName", spellId = 999001, type = "spell" },
		{ list = "timers", option = "TimerMinor", spellId = minor.spellId, type = "next" },
		{ list = "timers", option = "TimerVariant", spellId = variant.spellIds[#variant.spellIds], type = "cd" },
		{ list = "timers", option = "TimerBerserk", spellId = minor.spellId, type = "berserk" },
		{ list = "timers", option = "TimerUnknown", spellId = 999002, type = "cd" },
		{ list = "announces", option = "WarnNoSpell", spellId = "custom", type = "spell" },
		{ list = "announces", option = "WarnUserOff", spellId = minor.spellId, type = "spell", value = false },
		{ list = "announces", option = "WarnString", spellId = minor.spellId, type = "spell", value = "Tank" },
	})
	local function options()
		local on = {}
		for option, value in pairs(mod.Options) do
			on[option] = value
		end
		return on
	end
	local before = options()

	ns.Focus:Apply()
	eq(ns.Focus:GetHiddenCount(), 0, "off by default: nothing touched")

	slash("focus on")
	eq(ns.Focus:IsEnabled(), true)
	eq(mod.Options.TimerWanted, true, "important for my role stays")
	eq(mod.Options.WarnOtherRole, false, "important, but for another role")
	eq(mod.Options.SpecWarnByName, false, "matched by spell name")
	eq(mod.Options.TimerMinor, false, "not flagged as important")
	eq(mod.Options.TimerVariant, false, "matched by a difficulty variant id")
	eq(mod.Options.TimerBerserk, true, "berserk timers are never hidden")
	eq(mod.Options.TimerUnknown, true, "no journal entry: left alone")
	eq(mod.Options.WarnNoSpell, true)
	eq(mod.Options.WarnUserOff, false)
	eq(mod.Options.WarnString, "Tank", "only plain on/off switches are touched")
	eq(ns.Focus:GetHiddenCount(), 4)
	assert(ns.db.focus.saved.Festergut.TimerMinor and not ns.db.focus.saved.Festergut.WarnUserOff, "only own switches are recorded")
	assert(stub.chat[#stub.chat]:find("4", 1, true), "the chat line names the count")

	ns.Focus:Apply()
	eq(ns.Focus:GetHiddenCount(), 4, "applying twice changes nothing")

	-- Another role wants other things.
	slash("role " .. notForTank.roles[1])
	eq(mod.Options.WarnOtherRole, true)
	eq(mod.Options.SpecWarnByName, true)
	eq(mod.Options.TimerMinor, false)
	slash("role tank")
	eq(mod.Options.WarnOtherRole, false)

	-- A logout leaves the user's own settings in DBM's saved variables. The next login applies
	-- again (PLAYER_LOGIN calls Focus:Apply; firing the event twice would register everything twice).
	stub.fire("PLAYER_LOGOUT")
	for option, value in pairs(before) do
		eq(mod.Options[option], value, option .. " after logout")
	end
	eq(next(ns.db.focus.saved), nil)
	ns.Focus:Apply()
	eq(mod.Options.TimerMinor, false)

	-- A module that loads later is filtered shortly after its addon loaded ...
	local lateAbility = findAbility(ns.byKey["Rotface"].boss, function(a) return not a.important end)
	local late = fakeMod("Rotface", { { list = "timers", option = "TimerLate", spellId = lateAbility.spellId, type = "cd" } })
	stub.fire("ADDON_LOADED", "DBM-Icecrown")
	eq(late.Options.TimerLate, true, "not before DBM attached the saved options")
	stub.runScheduled()
	eq(late.Options.TimerLate, false)
	-- ... and at the latest on the pull.
	late.Options = { TimerLate = true } -- DBM swapped the table (profile change)
	stub.dbmEvent("DBM_Pull", { id = "Rotface" }, 0)
	eq(late.Options.TimerLate, false)
	stub.dbmEvent("DBM_Wipe", { id = "Rotface" })

	slash("focus off")
	for option, value in pairs(before) do
		eq(mod.Options[option], value, option .. " after focus off")
	end
	eq(late.Options.TimerLate, true)
	eq(ns.Focus:GetHiddenCount(), 0)
	eq(next(ns.db.focus.saved), nil)

	-- Crash recovery: a session that ended without a logout left a switch off and its record
	-- behind. The next login replays the record even though Focus mode is off by then.
	mod.Options.TimerMinor = false
	ns.db.focus.saved = { Festergut = { TimerMinor = true } }
	ns.Focus:Apply()
	eq(mod.Options.TimerMinor, true)
	eq(next(ns.db.focus.saved), nil)
	slash("focus") -- toggles
	eq(ns.Focus:IsEnabled(), true)
	slash("focus")
	eq(ns.Focus:IsEnabled(), false)
	stub.mods = {}
	ns.db.role = "auto"
	resetCompact()
end)

test("arrows follow the marking debuff", function()
	resetCompact()
	ns.db.role = "ranged"
	enterRaid("Icecrown Citadel", "normal10")
	local PLAYER, NPC = 0x514, 0xa48
	local function aura(event, spellId, name, flags)
		stub.fire("COMBAT_LOG_EVENT_UNFILTERED", env.now, event, stub.guid(36626), "Boss", NPC, "0x01", name, flags or PLAYER,
			spellId, GetSpellInfo(spellId), 1, "DEBUFF")
	end
	local function last()
		return stub.arrow.calls[#stub.arrow.calls]
	end
	env.raid = { Anna = true, Bert = true }
	env.positions = { Me = { 0.5, 0.5 }, Anna = { 0.9, 0.5 }, Bert = { 0.55, 0.5 } }

	-- Festergut: run to a Gas Spore carrier.
	local spore = findAbility(ns.byKey["Festergut"].boss, function(a) return a.arrow end)
	eq(spore.arrow.mode, "to")
	aura("SPELL_AURA_APPLIED", spore.arrow.aura, "Anna")
	eq(#stub.arrow.calls, 0, "nothing outside an encounter")
	stub.dbmEvent("DBM_Pull", { id = "Festergut" }, 0)
	assert(ns.Arrows:IsActive())
	aura("SPELL_AURA_APPLIED", spore.arrow.aura, "Stranger")
	aura("SPELL_AURA_APPLIED", spore.arrow.aura, "Anna", NPC)
	eq(#stub.arrow.calls, 0, "only players of my raid count")
	aura("SPELL_AURA_APPLIED", spore.arrow.aura, "Anna")
	eq(last().mode, "to")
	eq(last().target, "Anna")
	eq(last().time, spore.arrow.time)
	aura("SPELL_AURA_APPLIED", spore.arrow.aura, "Bert")
	eq(last().target, "Bert", "the nearest carrier wins")
	aura("SPELL_AURA_APPLIED", spore.arrow.aura, "Me")
	eq(stub.arrow.shown, false, "a carrier gets no arrow")
	aura("SPELL_AURA_REMOVED", spore.arrow.aura, "Me")
	eq(stub.arrow.shown, true)
	aura("SPELL_AURA_REMOVED", spore.arrow.aura, "Bert")
	eq(last().target, "Anna")
	aura("SPELL_AURA_REMOVED", spore.arrow.aura, "Anna")
	eq(stub.arrow.shown, false, "hidden when nobody is marked")

	-- An arrow of a boss module is not replaced, and not hidden by us.
	stub.arrow.shown = true
	local count = #stub.arrow.calls
	aura("SPELL_AURA_APPLIED", spore.arrow.aura, "Anna")
	eq(#stub.arrow.calls, count)
	aura("SPELL_AURA_REMOVED", spore.arrow.aura, "Anna")
	eq(stub.arrow.shown, true)
	stub.arrow.shown = false

	aura("SPELL_AURA_APPLIED", spore.arrow.aura, "Anna")
	eq(stub.arrow.shown, true)
	stub.dbmEvent("DBM_Kill", { id = "Festergut" })
	eq(stub.arrow.shown, false, "the end of the fight hides the arrow")
	assert(not ns.Arrows:IsActive())

	-- Sindragosa: away from a beacon, with the distance from the data.
	local beacon = findAbility(ns.byKey["Sindragosa"].boss, function(a) return a.arrow end)
	stub.dbmEvent("DBM_Pull", { id = "Sindragosa" }, 0)
	aura("SPELL_AURA_APPLIED", beacon.arrow.aura, "Anna")
	eq(last().mode, "away")
	eq(last().distance, beacon.arrow.distance)
	stub.dbmEvent("DBM_Wipe", { id = "Sindragosa" })

	-- Lana'thel: only linked players see the arrow, pointing at their partner.
	local pact = findAbility(ns.byKey["Lanathel"].boss, function(a) return a.arrow end)
	eq(pact.arrow.show, "marked")
	stub.dbmEvent("DBM_Pull", { id = "Lanathel" }, 0)
	count = #stub.arrow.calls
	aura("SPELL_AURA_APPLIED", pact.arrow.aura, "Anna")
	eq(#stub.arrow.calls, count, "not linked: no arrow")
	aura("SPELL_AURA_APPLIED", pact.arrow.aura, "Me")
	eq(last().target, "Anna")
	eq(last().mode, "to")
	aura("SPELL_AURA_REMOVED", pact.arrow.aura, "Me")
	eq(stub.arrow.shown, false)
	stub.dbmEvent("DBM_Wipe", { id = "Lanathel" })

	-- Switched off.
	slash("arrows off")
	eq(ns.db.arrows, false)
	stub.dbmEvent("DBM_Pull", { id = "Festergut" }, 0)
	assert(not ns.Arrows:IsActive())
	stub.dbmEvent("DBM_Wipe", { id = "Festergut" })
	slash("arrows on")
	eq(ns.db.arrows, true)

	env.raid, env.positions = {}, {}
	ns.db.role = "auto"
	leaveRaid()
	resetCompact()
end)

test("every arrow in the data can be shown", function()
	for key, entry in pairs(ns.byKey) do
		for _, phase in ipairs(entry.boss.phases) do
			for _, ability in ipairs(phase.abilities) do
				local arrow = ability.arrow
				if arrow then
					local where = key .. " / " .. ns:GetAbilityName(ability)
					assert(arrow.mode == "to" or arrow.mode == "away", where .. ": mode")
					eq(type(arrow.aura), "number", where .. ": aura")
					assert(arrow.show == nil or arrow.show == "marked", where .. ": show")
					assert(L["TIP_ARROW_" .. arrow.mode], where)
				end
			end
		end
	end
end)

test("options panel in DBM-GUI", function()
	resetCompact()
	eq(#stub.guiCallbacks, 1, "registered for the GUI load")
	slash("options")
	eq(env.guiLoaded, true)
	eq(#stub.gui.panels, 1)
	local panel = stub.gui.panels[1]
	eq(panel.name, L.OPT_PANEL)
	eq(#panel.areas, 4)
	assert(DBM_GUI_OptionsFrame:IsShown())
	eq(DBM_GUI_OptionsFrame.tab, 2)
	eq(DBM_GUI_OptionsFrame.displayed, panel.frame)
	eq(DBM_GUI_OptionsFrame.tabs[2].selection, panel.frame)

	local checks, sliders, dropdowns, buttons = {}, {}, {}, {}
	for _, widget in ipairs(stub.gui.widgets) do
		local kind = widget.values and dropdowns or (widget.__type == "CheckButton" and checks)
			or (widget.__type == "Slider" and sliders) or buttons
		tinsert(kind, widget)
	end
	eq(#checks, 6)
	eq(#sliders, 2)
	eq(#dropdowns, 2)
	eq(#buttons, 3)

	-- Widgets show the saved values ...
	eq(checks[1]:GetChecked(), nil, "focus mode is off by default")
	eq(checks[2]:GetChecked(), 1, "arrows")
	eq(checks[3]:GetChecked(), 1, "measure timers")
	eq(dropdowns[1].value, "auto")
	eq(dropdowns[2].value, "shrink")
	eq(sliders[1]:GetValue(), 1)
	-- ... and write them back.
	checks[1]:Click()
	eq(ns.Focus:IsEnabled(), true)
	checks[1]:Click()
	eq(ns.Focus:IsEnabled(), false)
	checks[2]:Click()
	eq(ns.db.arrows, false)
	checks[2]:Click()
	eq(ns.db.arrows, true)
	checks[3]:Click()
	eq(ns.db.observe, false)
	checks[3]:Click()
	eq(ns.db.observe, true)
	checks[5]:Click()
	eq(ns.db.compact.onTarget, false)
	checks[5]:Click()
	dropdowns[1].callfunc("melee")
	eq((ns:GetRole()), "melee")
	dropdowns[1].callfunc("auto")
	dropdowns[2].callfunc("hide")
	eq(ns.db.compact.combat, "hide")
	dropdowns[2].callfunc("shrink")
	sliders[1]:SetValue(0.8)
	eq(ns.db.main.scale, 0.8)
	sliders[1]:SetValue(1)
	sliders[2]:SetValue(1.25)
	eq(ns.db.compact.scale, 1.25)
	sliders[2]:SetValue(1)

	buttons[3]:Click() -- show compact panel
	assert(DBMJournalCompactFrame:IsShown())
	DBMJournalCompactFrame:Hide()
	buttons[1]:Click() -- open journal
	assert(DBMJournalFrame:IsShown())
	DBMJournalFrame:Hide()

	slash("options") -- a second time must not build a second panel
	eq(#stub.gui.panels, 1)
end)

test("right-click on DBM's minimap icon toggles the journal", function()
	local launcher = stub.launcher
	DBMJournalFrame:Hide()
	launcher.OnClick(nil, "RightButton")
	assert(DBMJournalFrame:IsShown(), "opens")
	launcher.OnClick(nil, "RightButton")
	assert(not DBMJournalFrame:IsShown(), "closes")
	eq(#stub.launcherClicks, 0, "DBM does not see the plain right-click")

	-- Everything else still reaches DBM.
	launcher.OnClick(nil, "LeftButton")
	env.alt = true
	launcher.OnClick(nil, "RightButton")
	env.alt = false
	env.shift = true
	launcher.OnClick(nil, "RightButton")
	env.shift = false
	eq(table.concat(stub.launcherClicks, " "), "LeftButton RightButton RightButton")
	assert(not DBMJournalFrame:IsShown())

	GameTooltip.__lines = {}
	launcher.OnTooltipShow(GameTooltip)
	eq(GameTooltip.__lines[1], "Deadly Boss Mods", "DBM's own tooltip first")
	eq(GameTooltip.__lines[2], L.MINIMAP_HINT)

	ns.Minimap:Hook() -- a second call must not wrap the handlers again
	launcher.OnClick(nil, "RightButton")
	assert(DBMJournalFrame:IsShown())
	DBMJournalFrame:Hide()
end)

test("the close button lies above the title bar and closes the window", function()
	ns.Main:Open()
	local main = ns.Main
	assert(main.close:GetFrameLevel() > main.titleBar:GetFrameLevel(), "the drag handle must not cover the button")
	eq(main.titleBar:GetFrameLevel(), main.frame:GetFrameLevel() + 1)
	DBMJournalFrameClose:Click()
	assert(not DBMJournalFrame:IsShown())
end)

test("slash command help and unknown input", function()
	local before = #stub.chat
	slash("help")
	eq(#stub.chat - before, #L.SLASH_HELP)
	slash("compact")
	assert(DBMJournalCompactFrame:IsShown())
	DBMJournalCompactFrame:Hide()
end)

io.write(("%d passed, %d failed\n"):format(passed, failed))
io.flush()

-- The ElvUI look needs ElvUI before the addon loads, so it has a process of its own.
local skin = os.execute(('"%s" "%s/skin.lua"'):format(arg[-1] or "lua5.1", here))
os.exit((failed == 0 and skin == 0) and 0 or 1)
