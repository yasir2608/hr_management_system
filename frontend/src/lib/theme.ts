/** Saved light/dark choice in localStorage. */
export const THEME_STORAGE_KEY = "theme";

/**
 * Inline <head> script (app/layout.tsx): sets <html data-theme> before the page paints, so there is
 * no flash of the wrong theme. Uses the saved choice, else the system setting, and keeps following
 * the system setting until the user picks a theme with the toggle.
 */
export const themeInitScript = `(function(){try{
var k=${JSON.stringify(THEME_STORAGE_KEY)},d=document.documentElement,m=window.matchMedia("(prefers-color-scheme: dark)");
function saved(){try{var v=localStorage.getItem(k);return v==="light"||v==="dark"?v:null}catch(e){return null}}
function apply(){d.dataset.theme=saved()||(m.matches?"dark":"light")}
apply();m.addEventListener("change",function(){if(!saved())apply()});
}catch(e){}})();`;
