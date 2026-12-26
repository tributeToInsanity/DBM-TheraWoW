local _, ns = ...
local L, UI = ns.L, ns.UI

-- The journal window: raid and boss selection on the left, the selected boss
-- on the right. What the right side shows is rendered by UI/Tabs.lua.

local Main = {}
ns.Main = Main

local WIDTH, HEIGHT = 800, 540
local PAD = 12
local LEFT_WIDTH = 190
local RIGHT_X = PAD * 2 + LEFT_WIDTH
local RIGHT_WIDTH = WIDTH - RIGHT_X - PAD
local SCROLLBAR_WIDTH = 26
local CONTENT_WIDTH = RIGHT_WIDTH - SCROLLBAR_WIDTH
local BOSS_BUTTON_HEIGHT = 24
local MIN_SCALE, MAX_SCALE = 0.5, 1.5

local TABS = { "overview", "abilities", "strategy", "timers", "group" }
local FILTERS = { "mine", "all", "tank", "healer", "melee", "ranged" }
-- Tabs whose content depends on the role filter.
local FILTERED_TABS = { abilities = true, strategy = true }

Main.MIN_SCALE, Main.MAX_SCALE = MIN_SCALE, MAX_SCALE

---------------------------------------------------------------------------
--  Selection
---------------------------------------------------------------------------

local function firstBossOf(raidKey)
	local raid = ns:GetRaid(raidKey)
	local boss = raid and raid.bosses[1]
	return boss and ns.byKey[boss.key]
end

-- The selected boss as { raid = key, boss = table }. Falls back to the first
-- boss of the first raid, so it only returns nil when there is no data.
function Main:GetSelection()
	local key = ns.db.main.boss
	local entry = key and ns.byKey[key]
	if entry then
		return entry
	end
	local raid = ns.raids[1]
	return raid and firstBossOf(raid.key)
end

function Main:Select(entry)
	if not entry then
		return
	end
	ns.db.main.boss = entry.boss.key
	self.lastBoss = self.lastBoss or {}
	self.lastBoss[entry.raid] = entry.boss.key
	self:Update()
end

function Main:SelectRaid(raidKey)
	-- Return to the boss that was open in this raid before, if any.
	local remembered = self.lastBoss and self.lastBoss[raidKey]
	self:Select(remembered and ns.byKey[remembered] or firstBossOf(raidKey))
end

---------------------------------------------------------------------------
--  Frame
---------------------------------------------------------------------------

local function initRaidDropDown()
	local selected = Main:GetSelection()
	for _, raid in ipairs(ns.raids) do
		local info = UIDropDownMenu_CreateInfo()
		local key = raid.key
		info.text = raid.data.name
		info.value = key
		info.checked = selected and selected.raid == key
		info.func = function()
			Main:SelectRaid(key)
		end
		UIDropDownMenu_AddButton(info)
	end
end

local function createBossButton(parent, index)
	local button = UI.FlatButton(parent, LEFT_WIDTH, BOSS_BUTTON_HEIGHT, "GameFontHighlight")
	button.label:SetJustifyH("LEFT")
	button.label:ClearAllPoints()
	button.label:SetPoint("LEFT", button, "LEFT", 8, 0)
	button.label:SetPoint("RIGHT", button, "RIGHT", -4, 0)
	button:SetPoint("TOPLEFT", parent, "TOPLEFT", PAD, -66 - (index - 1) * (BOSS_BUTTON_HEIGHT + 2))
	button:SetScript("OnClick", function(self)
		PlaySound("igMainMenuOptionCheckBoxOn")
		Main:Select(self.entry)
	end)
	return button
end

function Main:Create()
	local db = ns.db.main

	local frame = CreateFrame("Frame", "DBMJournalFrame", UIParent)
	self.frame = frame
	frame:Hide()
	frame:SetWidth(WIDTH)
	frame:SetHeight(HEIGHT)
	frame:SetFrameStrata("MEDIUM")
	frame:SetToplevel(true)
	frame:EnableMouse(true)
	UI.SetBackdrop(frame)
	ns.Skin:Apply("window", frame)
	frame:SetScale(db.scale)
	UI.RestorePosition(frame, db, "CENTER", 0, 0)
	tinsert(UISpecialFrames, "DBMJournalFrame") -- closes with Escape

	-- Title bar, also the drag handle.
	local titleBar = CreateFrame("Frame", nil, frame)
	titleBar:SetPoint("TOPLEFT", frame, "TOPLEFT", 4, -4)
	titleBar:SetPoint("TOPRIGHT", frame, "TOPRIGHT", -4, -4)
	titleBar:SetHeight(24)
	local titleBg = UI.Fill(titleBar, "BACKGROUND", 1, 0.49, 0.04, 0.18)
	titleBg:SetAllPoints(titleBar)
	local title = UI.Text(titleBar, "GameFontNormal")
	title:SetPoint("LEFT", titleBar, "LEFT", 8, 0)
	title:SetJustifyV("MIDDLE")
	title:SetText(L.TITLE)
	local version = UI.Text(titleBar, "GameFontDisableSmall")
	version:SetPoint("LEFT", title, "RIGHT", 8, 0)
	version:SetJustifyV("MIDDLE")
	version:SetText(ns.version)
	UI.MakeMovable(frame, titleBar, db)
	self.titleBar = titleBar

	local close = CreateFrame("Button", "DBMJournalFrameClose", frame, "UIPanelCloseButton")
	self.close = close
	close:SetPoint("TOPRIGHT", frame, "TOPRIGHT", 0, 0)
	-- The title bar is the drag handle and lies under the button. Both are
	-- children of the window and so share a frame level, which leaves it to
	-- the client which of the two gets the mouse. Put the button on top.
	close:SetFrameLevel(titleBar:GetFrameLevel() + 2)
	close:SetScript("OnClick", function()
		frame:Hide()
	end)
	ns.Skin:Apply("close", close)

	-- Left pane
	local raidDropDown = CreateFrame("Frame", "DBMJournalRaidDropDown", frame, "UIDropDownMenuTemplate")
	self.raidDropDown = raidDropDown
	raidDropDown:SetPoint("TOPLEFT", frame, "TOPLEFT", PAD - 17, -32)
	UIDropDownMenu_SetWidth(raidDropDown, LEFT_WIDTH - 22)
	UIDropDownMenu_Initialize(raidDropDown, initRaidDropDown)
	ns.Skin:Apply("dropdown", raidDropDown)

	self.bossButtons = {}

	local roleText = UI.Text(frame, "GameFontDisableSmall")
	self.roleText = roleText
	roleText:SetPoint("BOTTOMLEFT", frame, "BOTTOMLEFT", PAD, PAD)
	roleText:SetWidth(LEFT_WIDTH)

	local divider = UI.Fill(frame, "ARTWORK", 1, 1, 1, 0.12)
	divider:SetWidth(1)
	divider:SetPoint("TOPLEFT", frame, "TOPLEFT", RIGHT_X - PAD / 2, -34)
	divider:SetPoint("BOTTOMLEFT", frame, "BOTTOMLEFT", RIGHT_X - PAD / 2, PAD)

	-- Right pane: boss name and difficulty
	local bossTitle = UI.Text(frame, "GameFontNormalLarge")
	self.bossTitle = bossTitle
	bossTitle:SetPoint("TOPLEFT", frame, "TOPLEFT", RIGHT_X, -38)

	local sizeCheck = UI.CheckButton(frame, L.SIZE_25, function(_, checked)
		db.size = checked and 25 or 10
		Main:Update()
	end)
	self.sizeCheck = sizeCheck
	sizeCheck:SetPoint("TOPRIGHT", frame, "TOPRIGHT", -PAD - sizeCheck.text:GetStringWidth() - 4, -34)

	local heroicCheck = UI.CheckButton(frame, L.HEROIC, function(_, checked)
		db.heroic = checked
		Main:Update()
	end)
	self.heroicCheck = heroicCheck
	heroicCheck:SetPoint("RIGHT", sizeCheck, "LEFT", -heroicCheck.text:GetStringWidth() - 10, 0)

	for _, check in ipairs({ sizeCheck, heroicCheck }) do
		check:SetScript("OnEnter", function(button)
			if button.locked then
				GameTooltip:SetOwner(button, "ANCHOR_BOTTOMLEFT")
				GameTooltip:AddLine(L.DIFFICULTY_AUTO, 1, 1, 1, true)
				GameTooltip:Show()
			end
		end)
		check:SetScript("OnLeave", function()
			GameTooltip:Hide()
		end)
	end

	-- Tabs
	self.tabButtons = {}
	for i, tab in ipairs(TABS) do
		local button = UI.FlatButton(frame, 104, 22, "GameFontHighlight")
		button:SetPoint("TOPLEFT", frame, "TOPLEFT", RIGHT_X + (i - 1) * 108, -64)
		button.label:SetText(L["TAB_" .. tab:upper()])
		button:SetScript("OnClick", function()
			PlaySound("igCharacterInfoTab")
			db.tab = tab
			Main:Update()
		end)
		self.tabButtons[tab] = button
	end

	-- Role filter
	local filterBar = CreateFrame("Frame", nil, frame)
	self.filterBar = filterBar
	filterBar:SetPoint("TOPLEFT", frame, "TOPLEFT", RIGHT_X, -92)
	filterBar:SetWidth(RIGHT_WIDTH)
	filterBar:SetHeight(20)
	local filterLabel = UI.Text(filterBar, "GameFontNormalSmall")
	filterLabel:SetPoint("LEFT", filterBar, "LEFT", 0, 0)
	filterLabel:SetJustifyV("MIDDLE")
	filterLabel:SetText(L.ROLE_FILTER)
	self.filterButtons = {}
	local previous
	for _, filter in ipairs(FILTERS) do
		local button = UI.FlatButton(filterBar, 62, 18)
		if previous then
			button:SetPoint("LEFT", previous, "RIGHT", 4, 0)
		else
			button:SetPoint("LEFT", filterLabel, "RIGHT", 8, 0)
		end
		button.label:SetText(L["ROLE_" .. filter])
		button:SetScript("OnClick", function()
			PlaySound("igMainMenuOptionCheckBoxOn")
			db.roleFilter = filter
			Main:Update()
		end)
		self.filterButtons[filter] = button
		previous = button
	end

	-- Content
	local scroll, content = UI.ScrollArea(frame)
	self.scroll, self.content = scroll, content
	scroll:SetPoint("BOTTOMRIGHT", frame, "BOTTOMRIGHT", -PAD - SCROLLBAR_WIDTH, PAD + 2)
	content:SetWidth(CONTENT_WIDTH)
	self.layout = UI.NewLayout(scroll, content, CONTENT_WIDTH)

	-- Scale grip
	local grip = CreateFrame("Button", nil, frame)
	grip:SetWidth(16)
	grip:SetHeight(16)
	grip:SetPoint("BOTTOMRIGHT", frame, "BOTTOMRIGHT", -3, 3)
	grip:SetNormalTexture("Interface\\ChatFrame\\UI-ChatIM-SizeGrabber-Up")
	grip:SetHighlightTexture("Interface\\ChatFrame\\UI-ChatIM-SizeGrabber-Highlight")
	grip:SetPushedTexture("Interface\\ChatFrame\\UI-ChatIM-SizeGrabber-Down")
	local function scaleToCursor()
		local cursorX = GetCursorPosition()
		local left = frame:GetLeft() * frame:GetEffectiveScale()
		Main:SetScale((cursorX - left) / (WIDTH * UIParent:GetEffectiveScale()))
	end
	grip:SetScript("OnMouseDown", function(button)
		button:SetScript("OnUpdate", scaleToCursor)
	end)
	local function stopScaling(button)
		button:SetScript("OnUpdate", nil)
	end
	grip:SetScript("OnMouseUp", stopScaling)
	grip:SetScript("OnHide", stopScaling)
	grip:SetScript("OnEnter", function(button)
		GameTooltip:SetOwner(button, "ANCHOR_TOPLEFT")
		GameTooltip:AddLine(L.TIP_DRAG_SCALE, 1, 1, 1)
		GameTooltip:Show()
	end)
	grip:SetScript("OnLeave", function()
		GameTooltip:Hide()
	end)
end

---------------------------------------------------------------------------
--  Update
---------------------------------------------------------------------------

local function setCheckLocked(check, locked)
	check.locked = locked
	if locked then
		check:Disable()
		check.text:SetTextColor(0.5, 0.5, 0.5)
	else
		check:Enable()
		check.text:SetTextColor(1, 1, 1)
	end
end

function Main:Update()
	if not self.frame or not self.frame:IsShown() then
		return
	end
	local entry = self:GetSelection()
	if not entry then
		return
	end
	local db = ns.db.main
	local raid, boss = ns:GetRaid(entry.raid), entry.boss
	local size, heroic, difficulty, fromInstance = ns:GetDifficulty()
	local myRole, isAuto = ns:GetRole()
	local tab = ns.Tabs[db.tab] and db.tab or "overview"

	-- Left pane
	UIDropDownMenu_SetText(self.raidDropDown, raid.name)
	for index, listed in ipairs(raid.bosses) do
		local button = self.bossButtons[index]
		if not button then
			button = createBossButton(self.frame, index)
			self.bossButtons[index] = button
		end
		button.entry = ns.byKey[listed.key]
		button.label:SetText(listed.name)
		button:SetSelected(listed == boss)
		button:Show()
	end
	for index = #raid.bosses + 1, #self.bossButtons do
		self.bossButtons[index]:Hide()
	end
	self.roleText:SetText((isAuto and L.MY_ROLE_AUTO or L.MY_ROLE):format(L["ROLE_" .. myRole]))

	-- Header
	self.bossTitle:SetText(boss.name)
	self.sizeCheck:SetChecked(size == 25)
	self.heroicCheck:SetChecked(heroic)
	setCheckLocked(self.sizeCheck, fromInstance)
	setCheckLocked(self.heroicCheck, fromInstance)

	for name, button in pairs(self.tabButtons) do
		button:SetSelected(name == tab)
	end
	for name, button in pairs(self.filterButtons) do
		button:SetSelected(name == db.roleFilter)
	end

	-- The filter bar only takes up room on the tabs it applies to.
	local filtered = FILTERED_TABS[tab]
	if filtered then
		self.filterBar:Show()
	else
		self.filterBar:Hide()
	end
	self.scroll:SetPoint("TOPLEFT", self.frame, "TOPLEFT", RIGHT_X, filtered and -120 or -94)

	local view = boss.key .. ":" .. tab
	if self.view ~= view then
		self.view = view
		self.scroll:SetVerticalScroll(0)
	end

	local layout = self.layout
	layout:Begin()
	ns.Tabs[tab](layout, {
		raid = raid,
		boss = boss,
		size = size,
		heroic = heroic,
		difficulty = difficulty,
		myRole = myRole,
		-- The role the filter stands for: "all" or one of the four roles.
		role = db.roleFilter == "mine" and myRole or db.roleFilter,
	})
	layout:End()
end

---------------------------------------------------------------------------
--  Public
---------------------------------------------------------------------------

function Main:Open(entry)
	if not self.frame then
		self:Create()
	end
	if entry then
		ns.db.main.boss = entry.boss.key
	end
	self.frame:Show()
	self:Update()
end

function Main:Toggle()
	if self.frame and self.frame:IsShown() then
		self.frame:Hide()
		return
	end
	-- Open on what the player is looking at: the targeted boss, or the raid
	-- they just entered. Otherwise the last selection stays.
	local entry = ns:GetUnitBoss("target")
	if not entry then
		local zoneRaid = ns:GetCurrentRaidKey()
		local current = self:GetSelection()
		if zoneRaid and zoneRaid ~= self.lastZoneRaid and current and current.raid ~= zoneRaid then
			entry = firstBossOf(zoneRaid)
		end
		self.lastZoneRaid = zoneRaid
	end
	self:Open(entry)
end

function Main:SetScale(scale)
	local db = ns.db.main
	scale = math.max(MIN_SCALE, math.min(MAX_SCALE, scale))
	if self.frame then
		UI.SetScaleKeepingCorner(self.frame, db, scale)
	else
		db.scale = scale
	end
end

function Main:ResetPosition()
	local db = ns.db.main
	db.x, db.y, db.scale = nil, nil, 1
	if self.frame then
		self.frame:SetScale(1)
		UI.RestorePosition(self.frame, db, "CENTER", 0, 0)
	end
end
