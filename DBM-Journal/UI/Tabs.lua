local _, ns = ...
local L, UI = ns.L, ns.UI

-- Renders the four tabs of the journal window into its scroll area.
--
-- A Layout stacks widgets from top to bottom and reuses them between
-- renders: Begin() hides everything, the tab function adds what it needs,
-- End() sets the scroll height.

local Tabs = {}
ns.Tabs = Tabs

local HEROIC_COLOR = "|cffff8040"
local GREY = "|cff999999"
local GOLD = "|cffffd100"
local YOU_COLOR = "|cff40ff40"
local SWAP_COLOR = "|cff66ccff"

---------------------------------------------------------------------------
--  Layout
---------------------------------------------------------------------------

local Layout = {}
Layout.__index = Layout

function UI.NewLayout(scroll, content, width)
	return setmetatable({
		scroll = scroll,
		content = content,
		width = width,
		y = 0,
		pools = {},
	}, Layout)
end

function Layout:Begin()
	for _, pool in pairs(self.pools) do
		for _, widget in ipairs(pool.items) do
			widget:Hide()
		end
		pool.used = 0
	end
	self.y = 0
end

function Layout:End()
	self.content:SetHeight(math.max(self.y, 1))
	self.scroll:UpdateScrollChildRect()
end

function Layout:Acquire(kind, create)
	local pool = self.pools[kind]
	if not pool then
		pool = { items = {}, used = 0 }
		self.pools[kind] = pool
	end
	pool.used = pool.used + 1
	local widget = pool.items[pool.used]
	if not widget then
		widget = create(self.content)
		pool.items[pool.used] = widget
	end
	widget:Show()
	return widget
end

function Layout:Space(height)
	self.y = self.y + height
end

local function createText(parent)
	return UI.Text(parent)
end

-- A wrapped block of text over the full width, minus the indent.
function Layout:Text(text, font, indent, gap)
	local fontObject = _G[font or "GameFontHighlight"]
	local block = self:Acquire("text", createText)
	indent = indent or 0
	block:SetFontObject(fontObject)
	block:SetTextColor(fontObject:GetTextColor())
	block:SetWidth(self.width - indent)
	block:SetText(text)
	block:ClearAllPoints()
	block:SetPoint("TOPLEFT", self.content, "TOPLEFT", indent, -self.y)
	self.y = self.y + block:GetStringHeight() + (gap or 6)
	return block
end

local function createRule(parent)
	local rule = parent:CreateTexture(nil, "ARTWORK")
	rule:SetTexture(1, 1, 1, 0.15)
	rule:SetHeight(1)
	return rule
end

-- A section heading with a thin line under it.
function Layout:Header(text, font)
	if self.y > 0 then
		self:Space(8)
	end
	self:Text(text, font or "GameFontNormalLarge", 0, 3)
	local rule = self:Acquire("rule", createRule)
	rule:ClearAllPoints()
	rule:SetPoint("TOPLEFT", self.content, "TOPLEFT", 0, -self.y)
	rule:SetWidth(self.width)
	self:Space(7)
end

-- Text with one paragraph per line break, each marked with a dash.
function Layout:Lines(text, font, indent)
	for line in text:gmatch("[^\n]+") do
		self:Text("- " .. line, font, indent, 4)
	end
	self:Space(2)
end

local function createButton(parent)
	return UI.Button(parent, "", 160, 22)
end

function Layout:Button(label, onClick)
	local button = self:Acquire("button", createButton)
	button:SetText(label)
	button:SetWidth(button:GetTextWidth() + 30)
	button:SetScript("OnClick", onClick)
	button:ClearAllPoints()
	button:SetPoint("TOPLEFT", self.content, "TOPLEFT", 0, -self.y)
	self.y = self.y + 28
	return button
end

---------------------------------------------------------------------------
--  Ability rows
---------------------------------------------------------------------------

local ICON_SIZE = 32
local TEXT_X = ICON_SIZE + 16
local TAGS_WIDTH = 170

local function showRowTooltip(self)
	local row = self:GetParent()
	UI.ShowAbilityTooltip(self, row.ability, row.difficulty)
end

local function hideTooltip()
	GameTooltip:Hide()
end

local function linkRowAbility(self)
	local row = self:GetParent()
	UI.LinkAbility(row.ability, row.difficulty)
end

local function createIcon(row, size)
	local icon = CreateFrame("Button", nil, row)
	icon:SetWidth(size)
	icon:SetHeight(size)
	icon.texture = icon:CreateTexture(nil, "ARTWORK")
	icon.texture:SetAllPoints(icon)
	icon.texture:SetTexCoord(0.07, 0.93, 0.07, 0.93)
	icon:SetScript("OnEnter", showRowTooltip)
	icon:SetScript("OnLeave", hideTooltip)
	icon:SetScript("OnClick", linkRowAbility)
	return icon
end

local function createAbilityRow(parent)
	local row = CreateFrame("Frame", nil, parent)
	row.stripe = UI.Fill(row, "BACKGROUND", 1, 1, 1, 0.04)
	row.stripe:SetAllPoints(row)
	row.marker = UI.Fill(row, "BORDER", 1, 0.49, 0.04, 0.9)
	row.marker:SetWidth(3)
	row.marker:SetPoint("TOPLEFT", row, "TOPLEFT", 0, 0)
	row.marker:SetPoint("BOTTOMLEFT", row, "BOTTOMLEFT", 0, 0)
	row.icon = createIcon(row, ICON_SIZE)
	row.icon:SetPoint("TOPLEFT", row, "TOPLEFT", 9, -5)
	row.name = UI.Text(row, "GameFontNormal")
	row.tags = UI.Text(row, "GameFontHighlightSmall", "RIGHT")
	row.body = UI.Text(row, "GameFontHighlight")
	row.heroic = UI.Text(row, "GameFontHighlight")
	row.timer = UI.Text(row, "GameFontHighlightSmall")
	return row
end

-- Places a text inside a row at the running offset and returns the new offset.
local function placeRowText(row, text, value, width, y)
	if not value then
		text:Hide()
		return y
	end
	text:SetWidth(width)
	text:SetText(value)
	text:ClearAllPoints()
	text:SetPoint("TOPLEFT", row, "TOPLEFT", TEXT_X, -y)
	text:Show()
	return y + text:GetStringHeight() + 4
end

local function abilityTags(ability)
	local tags = UI.RoleText(ability)
	if ability.heroicOnly then
		tags = tags .. "  " .. HEROIC_COLOR .. L.HEROIC_ONLY .. "|r"
	end
	if ability.size == 25 then
		tags = tags .. "  " .. GREY .. L.ONLY_25 .. "|r"
	elseif ability.size == 10 then
		tags = tags .. "  " .. GREY .. L.ONLY_10 .. "|r"
	end
	return tags
end

local function timerLine(ability, difficulty)
	local timer = ability.timer
	local text = ns:FormatTimer(timer, difficulty)
	if not text or text == "" then
		return nil
	end
	if (timer.first and timer.first.conditional) or (timer.cd and timer.cd.conditional) then
		text = text .. " (" .. L.TIMER_CONDITIONAL .. ")"
	end
	if timer.note then
		text = text .. " - " .. timer.note
	end
	return "|cff88bbdd" .. text .. "|r"
end

function Layout:Ability(ability, context)
	local row = self:Acquire("ability", createAbilityRow)
	local textWidth = self.width - TEXT_X - 8
	row.ability, row.difficulty = ability, context.difficulty
	row.icon.texture:SetTexture(ns:GetAbilityIcon(ability, context.difficulty))
	if ability.important then
		row.marker:Show()
		row.name:SetTextColor(1, 0.82, 0)
	else
		row.marker:Hide()
		row.name:SetTextColor(1, 1, 1)
	end

	row.tags:SetWidth(TAGS_WIDTH)
	row.tags:SetText(abilityTags(ability))
	row.tags:ClearAllPoints()
	row.tags:SetPoint("TOPRIGHT", row, "TOPRIGHT", -8, -7)

	local y = placeRowText(row, row.name, ns:GetAbilityName(ability), textWidth - TAGS_WIDTH - 6, 6)
	y = placeRowText(row, row.body, ability.text, textWidth, y)
	local heroicText = context.heroic and ability.heroicText
	y = placeRowText(row, row.heroic, heroicText and (HEROIC_COLOR .. L.HEROIC .. ":|r " .. heroicText), textWidth, y)
	y = placeRowText(row, row.timer, timerLine(ability, context.difficulty), textWidth, y)

	local height = math.max(y + 3, ICON_SIZE + 10)
	row:ClearAllPoints()
	row:SetPoint("TOPLEFT", self.content, "TOPLEFT", 0, -self.y)
	row:SetWidth(self.width)
	row:SetHeight(height)
	self.y = self.y + height + 4
end

---------------------------------------------------------------------------
--  Timer table rows
---------------------------------------------------------------------------

local COLUMNS = { name = 0, first = 250, cd = 340, seen = 430 }
local TIMER_ICON = 18

local function createTimerRow(parent)
	local row = CreateFrame("Frame", nil, parent)
	row.stripe = UI.Fill(row, "BACKGROUND", 1, 1, 1, 0.04)
	row.stripe:SetAllPoints(row)
	row.icon = createIcon(row, TIMER_ICON)
	row.icon:SetPoint("TOPLEFT", row, "TOPLEFT", 4, -3)
	row.name = UI.Text(row, "GameFontHighlight")
	row.first = UI.Text(row, "GameFontHighlight")
	row.cd = UI.Text(row, "GameFontHighlight")
	row.seen = UI.Text(row, "GameFontHighlight")
	row.sub = UI.Text(row, "GameFontDisableSmall")
	return row
end

-- cells: name, first, cd, seen, sub (optional second line). Without an
-- ability the row is the table header.
function Layout:TimerRow(cells, ability, context)
	local row = self:Acquire("timer", createTimerRow)
	local nameX = ability and TIMER_ICON + 10 or 4
	row.ability, row.difficulty = ability, context and context.difficulty
	if ability then
		row.icon.texture:SetTexture(ns:GetAbilityIcon(ability, context.difficulty))
		row.icon:Show()
		row.stripe:Show()
	else
		row.icon:Hide()
		row.stripe:Hide()
	end

	local r, g, b = 1, 1, 1
	if not ability then
		r, g, b = 1, 0.82, 0
	end
	local function cell(text, value, x, width)
		text:SetWidth(width)
		text:SetText(value or "")
		text:SetTextColor(r, g, b)
		text:ClearAllPoints()
		text:SetPoint("TOPLEFT", row, "TOPLEFT", x, -5)
	end
	cell(row.name, cells.name, nameX, COLUMNS.first - nameX - 6)
	cell(row.first, cells.first, COLUMNS.first, COLUMNS.cd - COLUMNS.first - 6)
	cell(row.cd, cells.cd, COLUMNS.cd, COLUMNS.seen - COLUMNS.cd - 6)
	cell(row.seen, cells.seen, COLUMNS.seen, self.width - COLUMNS.seen - 4)

	local height = 5 + math.max(row.name:GetStringHeight(), row.seen:GetStringHeight(), 12) + 4
	if cells.sub then
		row.sub:SetWidth(self.width - nameX - 4)
		row.sub:SetText(cells.sub)
		row.sub:ClearAllPoints()
		row.sub:SetPoint("TOPLEFT", row, "TOPLEFT", nameX, -height)
		row.sub:Show()
		height = height + row.sub:GetStringHeight() + 4
	else
		row.sub:Hide()
	end

	row:ClearAllPoints()
	row:SetPoint("TOPLEFT", self.content, "TOPLEFT", 0, -self.y)
	row:SetWidth(self.width)
	row:SetHeight(height)
	self.y = self.y + height + 2
end

---------------------------------------------------------------------------
--  Tabs
---------------------------------------------------------------------------

function Tabs.overview(layout, context)
	local boss = context.boss

	layout:Header(L.SUMMARY)
	layout:Text(boss.summary)

	layout:Header(L.IMPORTANT_FOR:format(L["ROLE_" .. context.myRole]))
	local important = ns:GetImportantAbilities(boss, context.myRole, context.size, context.heroic)
	if #important == 0 then
		layout:Text(GREY .. L.COMPACT_NONE .. "|r")
	end
	for _, ability in ipairs(important) do
		layout:Ability(ability, context)
	end

	layout:Header(L.PHASES)
	for _, phase in ipairs(boss.phases) do
		local line = "|cffffd100" .. phase.name .. "|r"
		if phase.trigger then
			line = line .. "  " .. GREY .. phase.trigger .. "|r"
		end
		layout:Text(line, nil, 0, 4)
	end

	local heroic = boss.difficulty and boss.difficulty.heroic
	if heroic and heroic ~= "" then
		layout:Header(L.HEROIC_CHANGES)
		layout:Text(heroic)
	end

	if boss.verify and #boss.verify > 0 then
		layout:Header(L.VERIFY)
		for _, note in ipairs(boss.verify) do
			layout:Text(GREY .. "- " .. note .. "|r", "GameFontHighlightSmall", 0, 4)
		end
	end
	layout:Space(8)
end

-- The core group slots seen from the player's role: the first slot of that
-- role is the player's own ("you" text), every other slot is filled by a bot,
-- with the bot text written for the player's role where there is one.
-- bossGroup may swap core slots for this fight ("setup"), optionally for one
-- raid size only ("setupSize").
function ns:GetGroupSlots(group, myRole, bossGroup, size)
	local setup = bossGroup and bossGroup.setup
	if setup and bossGroup.setupSize and bossGroup.setupSize ~= size then
		setup = nil
	end
	local list, placed = {}, false
	for _, core in ipairs(group and group.slots or {}) do
		local swap = setup and setup[core.id] and group.swaps and group.swaps[setup[core.id]]
		local slot = swap or core
		local mine = not placed and slot.role == myRole and slot.you ~= nil
		if mine then
			placed = true
		end
		local bot = slot.bot or {}
		tinsert(list, {
			name = slot.name,
			role = slot.role,
			mine = mine,
			swapped = swap ~= nil,
			text = mine and slot.you or bot[myRole] or bot.default,
		})
	end
	return list
end

-- Suggested group setup: the boss's own notes (shared, then for the player's
-- role), then the core slots for this fight with the player in their role's
-- slot, what larger groups add and the general notes. Follows the player's
-- role and the raid size, not the role filter.
function Tabs.group(layout, context)
	local boss, group, myRole = context.boss, context.raid.group, context.myRole
	if not group and not boss.group then
		layout:Text(GREY .. L.GROUP_NONE .. "|r")
		layout:Space(8)
		return
	end
	local roleName = L["ROLE_" .. myRole]
	local notes = boss.group
	if notes then
		layout:Header(L.GROUP_BOSS)
		if notes.all then
			layout:Lines(notes.all)
		end
		if notes[myRole] then
			layout:Text(YOU_COLOR .. L.GROUP_FOR_YOU:format(roleName) .. "|r", nil, 0, 4)
			layout:Lines(notes[myRole], nil, 8)
		end
	end
	if group then
		layout:Header(L.GROUP_SETUP)
		if group.intro then
			layout:Text(group.intro, nil, 0, 8)
		end
		layout:Text(GOLD .. L.GROUP_SIZE:format(group.base) .. "|r  " .. GREY .. L.GROUP_AS:format(roleName:lower()) .. "|r", nil, 0, 4)
		for _, slot in ipairs(ns:GetGroupSlots(group, myRole, notes, context.size)) do
			local name = (slot.mine and YOU_COLOR or slot.swapped and SWAP_COLOR or GOLD) .. slot.name .. "|r"
			layout:Text("- " .. name .. ": " .. slot.text, nil, 8, 4)
		end
		layout:Space(2)
		for _, entry in ipairs(notes and notes.sizes or group.sizes or {}) do
			layout:Text(GOLD .. L.GROUP_SIZE_MORE:format(entry.size) .. "|r", nil, 0, 4)
			layout:Lines(entry.lines, nil, 8)
		end
		if group.notes then
			layout:Header(L.GROUP_NOTES)
			layout:Lines(group.notes)
		end
	end
	layout:Space(8)
end

function Tabs.abilities(layout, context)
	local shown = 0
	for _, phase in ipairs(context.boss.phases) do
		local abilities = {}
		for _, ability in ipairs(phase.abilities) do
			if ns:IsAbilityActive(ability, context.size, context.heroic) and ns:IsAbilityForRole(ability, context.role) then
				tinsert(abilities, ability)
			end
		end
		if #abilities > 0 then
			layout:Header(phase.name)
			if phase.trigger then
				layout:Text(GREY .. phase.trigger .. "|r", "GameFontHighlightSmall", 0, 8)
			end
			for _, ability in ipairs(abilities) do
				layout:Ability(ability, context)
				shown = shown + 1
			end
		end
	end
	if shown == 0 then
		layout:Text(GREY .. L.NO_ABILITIES .. "|r")
	end
	layout:Space(8)
end

function Tabs.strategy(layout, context)
	local boss = context.boss
	local strategy = boss.strategy or {}

	local function section(key)
		local text = strategy[key]
		if not text or text == "" then
			return
		end
		local title = L["STRATEGY_" .. key]
		if key == context.myRole then
			title = title .. "  " .. GREY .. "(" .. L.ROLE_mine:lower() .. ")|r"
		end
		layout:Header(title)
		layout:Lines(text)
	end

	section("general")
	if context.role == "all" then
		for _, role in ipairs(ns.ROLES) do
			section(role)
		end
	else
		section(context.role)
	end

	local heroic = boss.difficulty and boss.difficulty.heroic
	if heroic and heroic ~= "" and context.heroic then
		layout:Header(L.HEROIC_CHANGES)
		layout:Text(heroic)
	end
	layout:Space(8)
end

function Tabs.timers(layout, context)
	local boss, raid = context.boss, context.raid

	layout:Text(GREY .. L.TIMERS_INTRO .. "|r", "GameFontHighlightSmall", 0, 10)
	layout:TimerRow({ name = L.COL_ABILITY, first = L.COL_FIRST, cd = L.COL_REPEAT, seen = L.COL_OBSERVED })

	local shown = 0
	for _, phase in ipairs(boss.phases) do
		for _, ability in ipairs(phase.abilities) do
			local timer = ability.timer
			if timer and ns:IsAbilityActive(ability, context.size, context.heroic) then
				local sub = timer.source
				if timer.firstSource and timer.firstSource ~= timer.source then
					sub = sub .. ", " .. L.TIMER_FIRST .. " " .. timer.firstSource
				end
				if (timer.first and timer.first.conditional) or (timer.cd and timer.cd.conditional) then
					sub = sub .. " - " .. L.TIMER_CONDITIONAL
				end
				if timer.firstNote then
					sub = sub .. " - " .. L.TIMER_FIRST .. " " .. timer.firstNote
				end
				if timer.note then
					sub = sub .. " - " .. timer.note
				end
				layout:TimerRow({
					name = ns:GetAbilityName(ability),
					first = ns:FormatRange(timer.first, context.difficulty) or "-",
					cd = ns:FormatRange(timer.cd, context.difficulty) or "-",
					seen = ns.Observed:Format(boss.key, context.difficulty, ability) or L.OBSERVED_NONE,
					sub = sub,
				}, ability, context)
				shown = shown + 1
			end
		end
	end
	if shown == 0 then
		layout:Text(GREY .. L.NO_TIMERS .. "|r")
	end

	layout:Space(10)
	if raid.source then
		layout:Text(GREY .. L.TIMERS_SOURCE:format(raid.source.repo, raid.source.commit:sub(1, 10)) .. "|r", "GameFontHighlightSmall", 0, 10)
	end
	if ns.db.observed[boss.key] then
		layout:Button(L.OBSERVED_RESET, function()
			ns.Observed:Reset(boss.key)
			ns:Print(L.OBSERVED_RESET_DONE:format(boss.name))
			ns:Refresh()
		end)
	end
	layout:Space(8)
end
