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
			for _, tab in ipairs({ "overview", "abilities", "strategy", "timers" }) do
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
	eq(renders, 17 * 4 * 6 * 2 * 2)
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
	local calibrated = { spellId = ability.spellId, timer = { observed = { first = { median = 11.5 }, cd = { min = 18, max = 21 } } } }
	eq(ns.Observed:Format("LordMarrowgar", "25N", calibrated), "11.5 / 18.0-21.0 (calibrated)")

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

test("options panel in DBM-GUI", function()
	resetCompact()
	eq(#stub.guiCallbacks, 1, "registered for the GUI load")
	slash("options")
	eq(env.guiLoaded, true)
	eq(#stub.gui.panels, 1)
	local panel = stub.gui.panels[1]
	eq(panel.name, L.OPT_PANEL)
	eq(#panel.areas, 3)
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
	eq(#checks, 4)
	eq(#sliders, 2)
	eq(#dropdowns, 2)
	eq(#buttons, 3)

	-- Widgets show the saved values ...
	eq(checks[1]:GetChecked(), 1, "measure timers")
	eq(dropdowns[1].value, "auto")
	eq(dropdowns[2].value, "shrink")
	eq(sliders[1]:GetValue(), 1)
	-- ... and write them back.
	checks[1]:Click()
	eq(ns.db.observe, false)
	checks[1]:Click()
	eq(ns.db.observe, true)
	checks[3]:Click()
	eq(ns.db.compact.onTarget, false)
	checks[3]:Click()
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

test("slash command help and unknown input", function()
	local before = #stub.chat
	slash("help")
	eq(#stub.chat - before, #L.SLASH_HELP)
	slash("compact")
	assert(DBMJournalCompactFrame:IsShown())
	DBMJournalCompactFrame:Hide()
end)

io.write(("%d passed, %d failed\n"):format(passed, failed))
os.exit(failed == 0 and 0 or 1)
