local _, ns = ...
local L = ns.L

-- Right-click on DBM's minimap icon opens or closes the journal.
--
-- DBM-Core is not changed for this. Its icon is a LibDataBroker launcher
-- named "DBM" (DBM-Core/modules/MinimapButton.lua), and LibDBIcon looks up
-- the launcher's OnClick and OnTooltipShow on every use, so both can be
-- wrapped from here. Other broker displays of the same launcher get the
-- right-click too.
--
-- What DBM does with clicks stays as it is: a plain left-click opens its
-- options, Alt+right-click toggles silent mode, Shift-clicks do nothing. Only
-- the plain right-click, which used to open the options as well, is taken.

local Minimap = {}
ns.Minimap = Minimap

function Minimap:Hook()
	if self.hooked then
		return
	end
	local broker = LibStub and LibStub("LibDataBroker-1.1", true)
	local launcher = broker and broker:GetDataObjectByName("DBM")
	if not launcher then
		return -- DBM leaves its minimap module out when the libraries are missing
	end
	self.hooked = true

	local onClick, onTooltipShow = launcher.OnClick, launcher.OnTooltipShow
	launcher.OnClick = function(frame, button)
		if button == "RightButton" and not IsAltKeyDown() and not IsShiftKeyDown() then
			ns.Main:Toggle()
		elseif onClick then
			onClick(frame, button)
		end
	end
	launcher.OnTooltipShow = function(tooltip)
		if onTooltipShow then
			onTooltipShow(tooltip)
		end
		tooltip:AddLine(L.MINIMAP_HINT, 1, 0.49, 0.04)
	end
end
