-- A minimal stand-in for the WoW 3.3.5a client, enough to load DBM-Journal
-- outside the game and drive it with events.
--
-- It is strict on purpose: widgets only have the methods listed below, all of
-- which exist in the 3.3.5a client, and only the listed frame templates can
-- be used. Calling anything else is an error, so a Retail-only call or a typo
-- fails the test instead of failing in game.

local stub = {}

-- State the tests change to simulate the game.
stub.env = {
	now = 1000,
	zone = "Dalaran",
	instanceType = "none",
	difficulty = "normal10",
	class = "DRUID",
	talents = { 0, 55, 16 }, -- points per tree
	libRole = nil, -- what LibGroupTalents reports for the player
	buffs = {}, -- spell ids on the player
	combat = false,
	units = {}, -- unit -> { guid = , player = , dead = }
	guiLoaded = false,
	shift = false,
	playerName = "Me",
	raid = {}, -- names of the other raid members
	positions = {}, -- unit or name -> { x, y } map position
	spellNames = {}, -- spell id -> name, for spells that share a name
}
local env = stub.env

stub.frames = {} -- every frame created, in order
stub.chat = {} -- lines printed to the chat frame
stub.links = {} -- links inserted into the chat edit box
stub.sounds = 0

---------------------------------------------------------------------------
--  Widgets
---------------------------------------------------------------------------

local function noop() end

local function approxWidth(text)
	-- Strip colour codes; about 6 px per character is close enough.
	text = tostring(text or ""):gsub("|c%x%x%x%x%x%x%x%x", ""):gsub("|r", "")
	return #text * 6
end

local Region = {}
function Region:GetName() return self.__name end
function Region:GetParent() return self.__parent end
function Region:SetParent(parent) self.__parent = parent end
function Region:GetObjectType() return self.__type end
function Region:Show()
	local was = self.__shown
	self.__shown = true
	if not was and self.__scripts and self.__scripts.OnShow then
		self.__scripts.OnShow(self)
	end
end
function Region:Hide()
	local was = self.__shown
	self.__shown = false
	if was and self.__scripts and self.__scripts.OnHide then
		self.__scripts.OnHide(self)
	end
end
function Region:IsShown() return self.__shown and true or false end
function Region:IsVisible()
	local region = self
	while region do
		if not region.__shown then
			return false
		end
		region = region.__parent
	end
	return true
end
function Region:SetPoint(point, ...)
	assert(type(point) == "string", "SetPoint: point must be a string")
	self.__points[point] = { ... }
end
function Region:ClearAllPoints() self.__points = {} end
function Region:SetAllPoints() self.__points = { ALL = {} } end
function Region:GetPoint() return "TOPLEFT", nil, "TOPLEFT", 0, 0 end
function Region:SetWidth(width)
	assert(type(width) == "number", "SetWidth: number expected")
	self.__width = width
end
function Region:SetHeight(height)
	assert(type(height) == "number", "SetHeight: number expected")
	self.__height = height
end
function Region:SetSize(width, height) self:SetWidth(width) self:SetHeight(height) end
function Region:GetWidth() return self.__width or 0 end
function Region:GetHeight() return self.__height or 0 end
function Region:GetSize() return self:GetWidth(), self:GetHeight() end
function Region:GetLeft() return next(self.__points) and 100 or nil end
function Region:GetTop() return next(self.__points) and 600 or nil end
function Region:GetRight() return next(self.__points) and 100 + self:GetWidth() or nil end
function Region:GetBottom() return next(self.__points) and 600 - self:GetHeight() or nil end
function Region:GetCenter() return 400, 300 end
Region.SetAlpha = noop
function Region:GetAlpha() return 1 end

local Texture = setmetatable({}, { __index = Region })
function Texture:SetTexture(...) self.__texture = { ... } end
function Texture:GetTexture() return self.__texture and self.__texture[1] end
Texture.SetTexCoord = noop
Texture.SetVertexColor = noop

local FontString = setmetatable({}, { __index = Region })
function FontString:SetText(text) self.__text = text ~= nil and tostring(text) or nil end
function FontString:SetFormattedText(fmt, ...) self.__text = fmt:format(...) end
function FontString:GetText() return self.__text end
function FontString:SetFontObject(font)
	assert(font ~= nil, "SetFontObject: font is nil")
	self.__font = font
end
function FontString:SetTextColor(r, g, b)
	assert(type(r) == "number" and type(g) == "number" and type(b) == "number", "SetTextColor: numbers expected")
end
function FontString:SetJustifyH(value) assert(value == "LEFT" or value == "RIGHT" or value == "CENTER") end
function FontString:SetJustifyV(value) assert(value == "TOP" or value == "MIDDLE" or value == "BOTTOM") end
function FontString:GetStringWidth() return approxWidth(self.__text) end
function FontString:GetStringHeight()
	if not self.__text or self.__text == "" then
		return 0
	end
	local width = self.__width
	local lines = 1
	if width and width > 0 then
		lines = math.ceil(approxWidth(self.__text) / width)
	end
	return math.max(lines, 1) * 12
end

local Frame = setmetatable({}, { __index = Region })
function Frame:CreateTexture(name, layer)
	assert(layer == nil or type(layer) == "string")
	return stub.newRegion(Texture, "Texture", name, self)
end
function Frame:CreateFontString(name, layer, template)
	local fontString = stub.newRegion(FontString, "FontString", name, self)
	if template then
		assert(_G[template], "unknown font template " .. tostring(template))
	end
	return fontString
end
function Frame:SetScript(script, handler)
	assert(stub.scripts[script], "unknown script type " .. tostring(script))
	self.__scripts[script] = handler
end
function Frame:GetScript(script) return self.__scripts[script] end
function Frame:HookScript(script, handler)
	local old = self.__scripts[script]
	self.__scripts[script] = function(...)
		if old then
			old(...)
		end
		handler(...)
	end
end
function Frame:RegisterEvent(event)
	assert(stub.events[event], "event does not exist in 3.3.5a: " .. tostring(event))
	self.__events[event] = true
end
function Frame:UnregisterEvent(event) self.__events[event] = nil end
function Frame:UnregisterAllEvents() self.__events = {} end
Frame.SetFrameStrata = noop
-- Like in the client, a frame starts one level above its parent.
function Frame:SetFrameLevel(level)
	assert(type(level) == "number" and level >= 0, "SetFrameLevel: non-negative number expected")
	self.__level = level
end
function Frame:GetFrameLevel()
	if self.__level then
		return self.__level
	end
	local parent = self.__parent
	return parent and parent.GetFrameLevel and parent:GetFrameLevel() + 1 or 1
end
Frame.SetToplevel = noop
Frame.EnableMouse = noop
Frame.EnableMouseWheel = noop
function Frame:SetMovable(movable) self.__movable = movable end
Frame.SetClampedToScreen = noop
Frame.RegisterForDrag = noop
function Frame:StartMoving() assert(self.__movable, "StartMoving on a frame that is not movable") end
Frame.StopMovingOrSizing = noop
function Frame:SetUserPlaced() assert(self.__movable, "SetUserPlaced on a frame that is not movable") end
function Frame:SetBackdrop(backdrop) assert(backdrop == nil or type(backdrop) == "table") end
Frame.SetBackdropColor = noop
Frame.SetBackdropBorderColor = noop
function Frame:SetScale(scale)
	assert(type(scale) == "number" and scale > 0, "SetScale: positive number expected")
	self.__scale = scale
end
function Frame:GetScale() return self.__scale or 1 end
function Frame:GetEffectiveScale() return self:GetScale() end
Frame.SetHitRectInsets = noop
function Frame:GetChildren() return unpack(self.__children) end

local Button = setmetatable({}, { __index = Frame })
function Button:SetText(text) self.__text = text end
function Button:GetText() return self.__text end
function Button:GetTextWidth() return approxWidth(self.__text) end
Button.SetNormalTexture = noop
Button.SetHighlightTexture = noop
Button.SetPushedTexture = noop
Button.SetNormalFontObject = noop
Button.SetHighlightFontObject = noop
Button.RegisterForClicks = noop
Button.LockHighlight = noop
Button.UnlockHighlight = noop
function Button:Enable() self.__disabled = false end
function Button:Disable() self.__disabled = true end
function Button:IsEnabled() return not self.__disabled and 1 or nil end
-- Test helper mirroring the client's Button:Click().
function Button:Click()
	if self.__disabled then
		return
	end
	if self.__type == "CheckButton" then
		self.__checked = not self.__checked
	end
	if self.__scripts.OnClick then
		self.__scripts.OnClick(self, "LeftButton")
	end
end

local CheckButton = setmetatable({}, { __index = Button })
function CheckButton:SetChecked(checked) self.__checked = checked and true or false end
function CheckButton:GetChecked() return self.__checked and 1 or nil end

local ScrollFrame = setmetatable({}, { __index = Frame })
function ScrollFrame:SetScrollChild(child) self.__child = child end
function ScrollFrame:SetVerticalScroll(value) self.__scroll = value end
function ScrollFrame:GetVerticalScroll() return self.__scroll or 0 end
ScrollFrame.UpdateScrollChildRect = noop

local Slider = setmetatable({}, { __index = Frame })
function Slider:SetMinMaxValues(low, high) self.__min, self.__max = low, high end
Slider.SetValueStep = noop
function Slider:SetValue(value)
	self.__value = value
	if self.__scripts.OnValueChanged then
		self.__scripts.OnValueChanged(self, value)
	end
end
function Slider:GetValue() return self.__value or 0 end

local GameTooltipProto = setmetatable({}, { __index = Frame })
function GameTooltipProto:SetOwner(owner, anchor)
	assert(owner and anchor, "SetOwner: owner and anchor expected")
	self.__lines = {}
end
function GameTooltipProto:SetHyperlink(link)
	assert(link:match("^spell:%d+$"), "unexpected hyperlink " .. tostring(link))
	tinsert(self.__lines, link)
end
function GameTooltipProto:AddLine(text) tinsert(self.__lines, tostring(text)) end
GameTooltipProto.ClearLines = noop

local types = {
	Frame = Frame,
	Button = Button,
	CheckButton = CheckButton,
	ScrollFrame = ScrollFrame,
	Slider = Slider,
	GameTooltip = GameTooltipProto,
}

stub.scripts = {
	OnEvent = true, OnUpdate = true, OnShow = true, OnHide = true, OnClick = true, OnEnter = true, OnLeave = true,
	OnDragStart = true, OnDragStop = true, OnMouseDown = true, OnMouseUp = true, OnMouseWheel = true,
	OnValueChanged = true,
}

-- Events the addon may register, all present in the 3.3.5a client.
stub.events = {
	ADDON_LOADED = true, PLAYER_LOGIN = true, PLAYER_TALENT_UPDATE = true, ACTIVE_TALENT_GROUP_CHANGED = true,
	UPDATE_SHAPESHIFT_FORM = true, PLAYER_TARGET_CHANGED = true, INSTANCE_ENCOUNTER_ENGAGE_UNIT = true,
	PLAYER_REGEN_DISABLED = true, PLAYER_REGEN_ENABLED = true, ZONE_CHANGED_NEW_AREA = true,
	UPDATE_INSTANCE_INFO = true, COMBAT_LOG_EVENT_UNFILTERED = true, PLAYER_LOGOUT = true,
	PLAYER_ENTERING_WORLD = true,
}

function stub.newRegion(proto, objectType, name, parent)
	local region = setmetatable({
		__type = objectType,
		__name = name,
		__parent = parent,
		__shown = true,
		__points = {},
		__scripts = {},
		__events = {},
		__children = {},
	}, {
		__index = function(_, key)
			local method = proto[key]
			if method == nil and type(key) == "string" and key:sub(1, 2) ~= "__" and key:match("^%u") then
				error(objectType .. " has no method " .. key .. " in the 3.3.5a stub", 2)
			end
			return method
		end,
	})
	if name then
		_G[name] = region
	end
	return region
end

-- Named child regions the Blizzard templates create.
local templates = {
	UIPanelButtonTemplate = { "Text" },
	UIPanelCloseButton = {},
	UICheckButtonTemplate = { "Text" },
	UIPanelScrollFrameTemplate = { "ScrollBar" },
	UIDropDownMenuTemplate = { "Text", "Middle", "Left", "Right", "Button" },
	OptionsSliderTemplate = { "Text", "Low", "High" },
}

function CreateFrame(frameType, name, parent, template)
	local proto = types[frameType]
	assert(proto, "unsupported frame type " .. tostring(frameType))
	local frame = stub.newRegion(proto, frameType, name, parent)
	if template then
		local children = templates[template]
		assert(children, "template is not in the 3.3.5a stub: " .. tostring(template))
		assert(name, "a frame using " .. template .. " needs a global name")
		for _, suffix in ipairs(children) do
			local childProto = suffix == "Text" and FontString or (suffix == "Button" and Button or Texture)
			if suffix == "ScrollBar" then
				childProto = Slider
			end
			stub.newRegion(childProto, suffix, name .. suffix, frame)
		end
	end
	if parent and parent.__children then
		tinsert(parent.__children, frame)
	end
	tinsert(stub.frames, frame)
	return frame
end

-- Sends an event to every frame registered for it.
function stub.fire(event, ...)
	for _, frame in ipairs(stub.frames) do
		if frame.__events[event] and frame.__scripts.OnEvent then
			frame.__scripts.OnEvent(frame, event, ...)
		end
	end
end

function stub.guid(npcId)
	return ("0xF1300%05X000001"):format(npcId)
end

---------------------------------------------------------------------------
--  Globals of the client
---------------------------------------------------------------------------

tinsert, tremove = table.insert, table.remove
function wipe(t)
	for key in pairs(t) do
		t[key] = nil
	end
	return t
end
bit = {
	band = function(a, b)
		local result, value = 0, 1
		while a > 0 and b > 0 do
			if a % 2 == 1 and b % 2 == 1 then
				result = result + value
			end
			a, b, value = math.floor(a / 2), math.floor(b / 2), value * 2
		end
		return result
	end,
}

UIParent = CreateFrame("Frame", "UIParent")
UIParent:SetWidth(1024)
UIParent:SetHeight(768)
GameTooltip = CreateFrame("GameTooltip", "GameTooltip", UIParent)
GameTooltip.__lines = {}
GameTooltip:Hide()
DEFAULT_CHAT_FRAME = {
	AddMessage = function(_, text)
		tinsert(stub.chat, text)
	end,
}
UISpecialFrames = {}
SlashCmdList = {}

for _, font in ipairs({
	"GameFontNormal", "GameFontHighlight", "GameFontDisable", "GameFontNormalSmall", "GameFontHighlightSmall",
	"GameFontDisableSmall", "GameFontNormalLarge", "GameFontHighlightLarge",
}) do
	_G[font] = {
		GetTextColor = function()
			return 1, 1, 1, 1
		end,
	}
end

function GetTime() return env.now end
function GetCursorPosition() return 500, 300 end
function IsShiftKeyDown() return env.shift end
function IsAltKeyDown() return env.alt end
function PlaySound(name)
	assert(type(name) == "string")
	stub.sounds = stub.sounds + 1
end
function ChatEdit_InsertLink(link) tinsert(stub.links, link) return true end

function GetSpellInfo(spellId)
	assert(type(spellId) == "number", "GetSpellInfo: spell id expected")
	return env.spellNames[spellId] or ("Spell " .. spellId), "", "Interface\\Icons\\Spell_" .. spellId
end
function GetSpellLink(spellId) return "|cff71d5ff|Hspell:" .. spellId .. "|h[Spell " .. spellId .. "]|h|r" end
function GetRealZoneText() return env.zone end
function GetInstanceInfo() return env.zone, env.instanceType, 1, "", 10, 0, false end
function GetAddOnMetadata(_, field) return stub.toc[field] end
function IsAddOnLoaded(name)
	if name == "DBM-GUI" then
		return env.guiLoaded and 1 or nil
	end
	return 1
end
function GetNumTalentTabs() return 3 end
function GetTalentTabInfo(tab) return "Tree " .. tab, "", env.talents[tab] end
function GetActiveTalentGroup() return 1 end
function UnitExists(unit) return env.units[unit] and 1 or nil end
function UnitIsPlayer(unit) return env.units[unit] and env.units[unit].player and 1 or nil end
function UnitIsDead(unit) return env.units[unit] and env.units[unit].dead and 1 or nil end
function UnitGUID(unit) return env.units[unit] and env.units[unit].guid end
function UnitClass() return env.class, env.class end
function UnitAffectingCombat() return env.combat and 1 or nil end
function UnitName(unit)
	assert(unit == "player", "UnitName: only the player is stubbed")
	return env.playerName
end
function UnitInRaid(unit) return env.raid[unit] and 1 or nil end
function UnitInParty() return nil end
function GetPlayerMapPosition(unit)
	local position = env.positions[unit == "player" and env.playerName or unit]
	if position then
		return position[1], position[2]
	end
	return 0, 0
end
COMBATLOG_OBJECT_TYPE_PLAYER = 0x00000400

-- Drop-down menus: the test opens the menu by calling the init function.
stub.dropdown = { buttons = {} }
function UIDropDownMenu_CreateInfo() return {} end
function UIDropDownMenu_AddButton(info) tinsert(stub.dropdown.buttons, info) end
function UIDropDownMenu_Initialize(frame, init) frame.__init = init end
function UIDropDownMenu_SetWidth(frame, width) frame:SetWidth(width + 50) end
function UIDropDownMenu_SetText(frame, text) frame.__text = text end
function stub.openDropDown(frame)
	stub.dropdown.buttons = {}
	frame.__init(frame, 1)
	return stub.dropdown.buttons
end

---------------------------------------------------------------------------
--  DBM
---------------------------------------------------------------------------

stub.callbacks = {}
stub.guiCallbacks = {}

DBM = {}
function DBM:RegisterCallback(event, handler)
	stub.callbacks[event] = stub.callbacks[event] or {}
	tinsert(stub.callbacks[event], handler)
end
function DBM:GetCIDFromGUID(guid) return tonumber(guid:sub(8, 12), 16) or 0 end
function DBM:GetCurrentInstanceDifficulty() return env.difficulty end
function DBM:UnitBuff(_, spellId) return env.buffs[spellId] and ("Spell " .. spellId) or nil end
function DBM:RegisterOnGuiLoadCallback(handler) tinsert(stub.guiCallbacks, handler) end
function DBM:LoadGUI()
	if not env.guiLoaded then
		env.guiLoaded = true
		stub.installGui()
		for _, handler in ipairs(stub.guiCallbacks) do
			handler()
		end
	end
	DBM_GUI_OptionsFrame:Show()
end

-- Boss modules: tests register plain tables shaped like DBM's mod objects.
stub.mods = {}
function DBM:GetModByName(name) return stub.mods[name] end

-- Scheduler: tasks are kept until the test runs them.
stub.scheduled = {}
function DBM:Schedule(delay, func, ...)
	assert(type(delay) == "number" and type(func) == "function")
	tinsert(stub.scheduled, { func = func, args = { ... } })
end
function DBM:Unschedule(func)
	for i = #stub.scheduled, 1, -1 do
		if stub.scheduled[i].func == func then
			tremove(stub.scheduled, i)
		end
	end
end
function stub.runScheduled()
	local tasks = stub.scheduled
	stub.scheduled = {}
	for _, task in ipairs(tasks) do
		task.func(unpack(task.args))
	end
end

-- DBM.Arrow with the signature of DBM-Core/DBM-Arrow.lua: a player name as first
-- argument, then an unused one, the hide distance and the hide time.
stub.arrow = { shown = false, calls = {} }
DBM.Arrow = {}
local function showArrow(mode, target, unused, distance, time)
	assert(type(target) == "string", "the stub only knows arrows to players")
	assert(unused == nil, "second argument is unused for player arrows")
	stub.arrow.shown = true
	tinsert(stub.arrow.calls, { mode = mode, target = target, distance = distance, time = time })
end
function DBM.Arrow:ShowRunTo(...) showArrow("to", ...) end
function DBM.Arrow:ShowRunAway(...) showArrow("away", ...) end
function DBM.Arrow:Hide() stub.arrow.shown = false end
function DBM.Arrow:IsShown() return stub.arrow.shown end

function stub.dbmEvent(event, ...)
	for _, handler in ipairs(stub.callbacks[event] or {}) do
		handler(event, ...)
	end
end

-- DBM's minimap launcher as DBM-Core/modules/MinimapButton.lua registers it.
-- stub.launcherClicks collects the clicks that reach DBM's own handler.
stub.launcherClicks = {}
stub.launcher = {
	type = "launcher",
	OnClick = function(_, button)
		tinsert(stub.launcherClicks, button)
	end,
	OnTooltipShow = function(tooltip)
		tooltip:AddLine("Deadly Boss Mods")
	end,
}

LibStub = setmetatable({}, {
	__call = function(_, name)
		if name == "LibDataBroker-1.1" then
			return {
				GetDataObjectByName = function(_, objectName)
					return objectName == "DBM" and stub.launcher or nil
				end,
			}
		end
		if name == "LibGroupTalents-1.0" then
			return {
				GetUnitRole = function()
					return env.libRole
				end,
				RegisterCallback = function(_, event, handler)
					assert(event == "LibGroupTalents_Update", "unexpected library event " .. tostring(event))
					stub.talentCallback = handler
				end,
			}
		end
	end,
})

-- The part of DBM-GUI the options panel uses.
function stub.installGui()
	local id = 0
	local function nextName()
		id = id + 1
		return "DBM_GUI_Option_" .. id
	end
	local area = {}
	area.__index = area
	function area:CreateCheckButton(label)
		assert(type(label) == "string")
		local button = CreateFrame("CheckButton", nextName(), self.frame)
		tinsert(stub.gui.widgets, button)
		return button
	end
	function area:CreateSlider(text, low, high)
		local slider = CreateFrame("Slider", nextName(), self.frame)
		slider:SetMinMaxValues(low, high)
		slider:SetScript("OnValueChanged", function(_, value)
			slider.__label = text:format(value)
		end)
		tinsert(stub.gui.widgets, slider)
		return slider
	end
	function area:CreateButton(title, width, height, onClick)
		local button = CreateFrame("Button", nextName(), self.frame)
		button:SetText(title)
		button:SetScript("OnClick", onClick)
		tinsert(stub.gui.widgets, button)
		return button
	end
	function area:CreateText(text)
		local holder = CreateFrame("Frame", nextName(), self.frame)
		local fontString = self.frame:CreateFontString(holder:GetName() .. "Text", "ARTWORK")
		fontString:SetText(text)
		return fontString
	end
	function area:CreateDropdown(title, values, _, value, onSelect)
		local dropdown = CreateFrame("Frame", nextName(), self.frame)
		dropdown.values, dropdown.callfunc = values, onSelect
		dropdown.value = value
		rawset(dropdown, "SetSelectedValue", function(self, selected)
			self.value = selected
		end)
		tinsert(stub.gui.widgets, dropdown)
		return dropdown
	end

	stub.gui = { panels = {}, widgets = {} }
	DBM_GUI = {}
	function DBM_GUI:CreateNewPanel(name, kind)
		assert(kind == "option")
		local panel = { frame = CreateFrame("Frame", nextName()), name = name, areas = {} }
		function panel:CreateArea(areaName)
			local created = setmetatable({ frame = CreateFrame("Frame", nextName(), self.frame), name = areaName }, area)
			tinsert(self.areas, created)
			return created
		end
		tinsert(stub.gui.panels, panel)
		return panel
	end
	function DBM_GUI:ShowHide(show)
		if show then
			DBM_GUI_OptionsFrame:Show()
		end
	end
	DBM_GUI_OptionsFrame = CreateFrame("Frame", "DBM_GUI_OptionsFrame")
	DBM_GUI_OptionsFrame:Hide()
	rawset(DBM_GUI_OptionsFrame, "tabs", { {}, {} })
	rawset(DBM_GUI_OptionsFrame, "ShowTab", function(self, tab)
		self.tab = tab
	end)
	rawset(DBM_GUI_OptionsFrame, "DisplayFrame", function(self, frame)
		self.displayed = frame
		-- DBM-GUI shows the panel, which runs the OnShow scripts of its widgets.
		for _, widget in ipairs(stub.gui.widgets) do
			if widget.__scripts.OnShow then
				widget.__scripts.OnShow(widget)
			end
		end
	end)
end

---------------------------------------------------------------------------
--  Addon loader
---------------------------------------------------------------------------

-- Loads an addon the way the client does: the files of its .toc in order,
-- each called with the addon name and the shared private table.
-- A fake ElvUI 6.09 (3.3.5a), as far as DBM-Journal/UI/Skin.lua uses it: the
-- global engine table, E.initialized, E:GetModule("Skins") with the Handle...
-- functions, and the SetTemplate method ElvUI adds to every frame. Each call
-- is written to the returned table's `calls` list as { kind, object, ... }.
-- ElvUI starts uninitialised, like before PLAYER_LOGIN; call fake.initialize().
function stub.installElvUI()
	local fake = { calls = {} }
	local function record(kind)
		return function(_, object, ...)
			assert(type(object) == "table" and object.__type, kind .. ": a widget is expected")
			if fake.fail == kind then
				error("fake ElvUI failure in " .. kind)
			end
			tinsert(fake.calls, { kind, object, ... })
		end
	end
	local S = {
		HandleButton = record("button"),
		HandleCheckBox = record("check"),
		HandleCloseButton = record("close"),
		HandleDropDownBox = record("dropdown"),
		HandleScrollBar = record("scrollbar"),
	}
	local E = { initialized = false }
	function E:GetModule(name, silent)
		assert(self == E, "GetModule needs the engine as self")
		if name == "Skins" and not fake.noSkins then
			return S
		end
		if not silent then
			error("module " .. tostring(name) .. " not found")
		end
	end
	function Frame:SetTemplate(template)
		assert(E.initialized, "SetTemplate before ElvUI was initialised")
		tinsert(fake.calls, { "window", self, template })
	end
	function fake.initialize()
		E.initialized = true
	end
	-- How often objects of a kind were skinned.
	function fake.count(kind)
		local count = 0
		for _, call in ipairs(fake.calls) do
			if call[1] == kind then
				count = count + 1
			end
		end
		return count
	end
	ElvUI = { E, {}, {}, {}, {} }
	fake.E, fake.S = E, S
	return fake
end

function stub.loadAddon(directory, addonName)
	local ns = {}
	stub.toc = {}
	local files = {}
	for line in io.lines(directory .. "/" .. addonName .. ".toc") do
		line = line:gsub("\r$", "")
		local field, value = line:match("^##%s*([^:]+):%s*(.-)%s*$")
		if field then
			stub.toc[field] = value
		elseif line ~= "" and line:sub(1, 1) ~= "#" then
			tinsert(files, (line:gsub("\\", "/")))
		end
	end
	for _, file in ipairs(files) do
		local chunk, message = loadfile(directory .. "/" .. file)
		if not chunk then
			error("cannot load " .. file .. ": " .. tostring(message))
		end
		chunk(addonName, ns)
	end
	for variable in (stub.toc.SavedVariables or ""):gmatch("[^,%s]+") do
		stub.savedVariables = stub.savedVariables or {}
		tinsert(stub.savedVariables, variable)
	end
	stub.fire("ADDON_LOADED", addonName)
	stub.fire("PLAYER_LOGIN")
	return ns, files
end

return stub
