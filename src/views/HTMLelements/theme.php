<?php /*
	Light/dark/system theme shared by frontend and backend. Include it in the head of the layout,
	so the page is not painted with the wrong theme.
	- buttons with data-theme-choice="light|dark|system" change the theme and get the "active" class
	- the "themechange" event is fired on document when the DOM is ready and at every change,
	  with event.detail.choice and event.detail.theme
	The choice is kept in the _uiTheme cookie: without it the system theme is followed.
*/ ?>
<script>
	var ThemeManager = {
		init: function() {
			//saving again renews the cookie: Safari keeps the ones written by js for 7 days only
			ThemeManager.choose(ThemeManager.getChoice());

			document.addEventListener("DOMContentLoaded", ThemeManager.apply);
			//the theme may have been changed in another tab
			document.addEventListener("visibilitychange", ThemeManager.apply);
			window.matchMedia("(prefers-color-scheme: dark)").addEventListener("change", ThemeManager.apply);
			document.addEventListener("click", function(e) {
				var button = e.target.closest("[data-theme-choice]");
				if(button) {
					e.preventDefault();
					ThemeManager.choose(button.getAttribute("data-theme-choice"));
				}
			});
		},
		getChoice: function() {
			var cookie = document.cookie.match(/(?:^|; )_uiTheme=(light|dark)/);
			return cookie ? cookie[1] : "system";
		},
		getTheme: function() {
			var choice = ThemeManager.getChoice();
			if(choice != "system") {
				return choice;
			}
			return window.matchMedia("(prefers-color-scheme: dark)").matches ? "dark" : "light";
		},
		choose: function(choice) {
			//"system" is stored as no cookie
			var maxAge = choice == "system" ? 0 : 31536000;
			document.cookie = "_uiTheme=" + choice + "; path=/; max-age=" + maxAge + "; SameSite=Lax";
			ThemeManager.apply();
		},
		apply: function() {
			var choice = ThemeManager.getChoice();
			var theme = ThemeManager.getTheme();
			document.documentElement.setAttribute("data-bs-theme", theme);
			document.querySelectorAll("[data-theme-choice]").forEach(function(button) {
				var isChosen = button.getAttribute("data-theme-choice") == choice;
				button.classList.toggle("active", isChosen);
				button.setAttribute("aria-pressed", isChosen);
			});
			document.dispatchEvent(new CustomEvent("themechange", {
				detail: {
					choice: choice,
					theme: theme
				}
			}));
		}
	};
	ThemeManager.init();
</script>
