local _, ns = ...
local L = ns.L

-- Optional ElvUI look for the journal's windows.
--
-- The windows are built from plain Blizzard templates and work without this
-- file's help. When ElvUI is loaded and the option is on, the window frames
-- and the template widgets are handed to ElvUI's own skin functions, so the
-- journal follows the user's ElvUI settings (pixel borders, backdrop colours,
-- check box style). Written against ElvUI 6.09 for 3.3.5a:
-- Modules/Skins/Skins.lua (S:Handle...) and Core/Toolkit.lua (SetTemplate).
--
-- ElvUI finishes its setup at PLAYER_LOGIN. Whatever is created before that
-- is queued and skinned once ElvUI reports itself initialised. Every call
-- into ElvUI is protected: another ElvUI version must not break the journal.
-- A skin cannot be taken off a frame again, so switching the option needs a
-- reload.

local Skin = {}
ns.Skin = Skin

local engine, skins -- ElvUI's engine and its Skins module, once both are usable
local unusable -- ElvUI is loaded, but not in a shape this file knows
local warned
local queue = {}

-- True when an ElvUI is loaded at all, whatever its state.
function Skin:IsAvailable()
	return type(ElvUI) == "table" and type(ElvUI[1]) == "table"
end

function Skin:IsEnabled()
	return not unusable and ns.db ~= nil and ns.db.elvui and self:IsAvailable()
end

local function ready()
	if engine then
		return true
	end
	local E = ElvUI[1]
	if not E.initialized then
		return false -- too early, try again later
	end
	local ok, S = pcall(E.GetModule, E, "Skins", true)
	if not ok or type(S) ~= "table" or type(S.HandleButton) ~= "function" then
		unusable = true
		return false
	end
	engine, skins = E, S
	return true
end

local handlers = {}

function handlers.window(frame)
	frame:SetTemplate("Transparent")
end

function handlers.button(button)
	skins:HandleButton(button)
end

function handlers.check(check)
	skins:HandleCheckBox(check)
end

function handlers.close(button)
	skins:HandleCloseButton(button)
end

function handlers.dropdown(frame)
	-- The second argument is the width ElvUI gives the frame; keep ours.
	skins:HandleDropDownBox(frame, frame:GetWidth())
end

function handlers.scrollbar(bar)
	skins:HandleScrollBar(bar)
end

local function run(kind, object)
	local ok, message = pcall(handlers[kind], object)
	if not ok and not warned then
		warned = true -- once is enough, the journal works without the skin
		ns:Print(L.SKIN_FAILED:format(tostring(message)))
	end
end

local function flush()
	if #queue == 0 or not ready() then
		return
	end
	local items = queue
	queue = {}
	for _, item in ipairs(items) do
		run(item[1], item[2])
	end
end

-- Skins one object. kind is "window", "button", "check", "close", "dropdown"
-- or "scrollbar". Does nothing without ElvUI or with the option off.
function Skin:Apply(kind, object)
	if not handlers[kind] then
		error("unknown skin kind " .. tostring(kind), 2)
	end
	if not self:IsEnabled() then
		return
	end
	if ready() then
		flush()
		run(kind, object)
	elseif not unusable then
		queue[#queue + 1] = { kind, object }
	end
end

-- For /dbmj skin and the options panel.
function Skin:SetEnabled(enabled)
	ns.db.elvui = enabled and true or false
end

-- PLAYER_ENTERING_WORLD comes after PLAYER_LOGIN, when ElvUI is set up.
local events = CreateFrame("Frame")
events:RegisterEvent("PLAYER_ENTERING_WORLD")
events:SetScript("OnEvent", function()
	if Skin:IsEnabled() then
		flush()
	end
end)
