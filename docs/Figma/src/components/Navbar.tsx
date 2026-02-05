import { useState } from "react";
import { Menu, X, Sun, Moon, Palette } from "lucide-react";
import { Button } from "./ui/button";
import { motion, AnimatePresence } from "motion/react";
import { useTheme, colorThemes } from "../context/ThemeContext";

interface NavbarProps {
  isLoggedIn?: boolean;
  onShowAds: () => void;
  onShowBlogs: () => void;
}

export function Navbar({ isLoggedIn = false, onShowAds, onShowBlogs }: NavbarProps) {
  const [isMenuOpen, setIsMenuOpen] = useState(false);
  const [showThemeOptions, setShowThemeOptions] = useState(false);
  const { mode, color, setMode, setColor } = useTheme();

  const loggedOutItems = [
    { label: "Login / Sign Up", onClick: () => console.log("Login") },
    { label: "Admin Login", onClick: () => console.log("Admin Login") },
    { label: "Terms & Conditions", onClick: () => console.log("Terms") },
    { label: "Contact Us", onClick: () => console.log("Contact") },
  ];

  const loggedInItems = [
    { label: "My Dashboard", onClick: () => console.log("Dashboard") },
    { label: "Pricing & Plan", onClick: () => console.log("Pricing") },
    { label: "Logout", onClick: () => console.log("Logout") },
  ];

  const menuItems = isLoggedIn ? loggedInItems : loggedOutItems;

  const getColorClasses = () => {
    const colors = {
      golden: "from-amber-400 to-orange-500",
      blue: "from-blue-400 to-cyan-500",
      purple: "from-purple-400 to-pink-500",
      green: "from-green-400 to-emerald-500",
      red: "from-red-400 to-rose-500",
      cyan: "from-cyan-400 to-teal-500",
    };
    return colors[color];
  };

  const getButtonColorClasses = () => {
    const colors = {
      golden: {
        outline: "border-amber-500/30 hover:bg-amber-500/10 text-amber-400",
        solid: "bg-gradient-to-r from-amber-500 to-orange-500 hover:from-amber-600 hover:to-orange-600",
      },
      blue: {
        outline: "border-blue-500/30 hover:bg-blue-500/10 text-blue-400",
        solid: "bg-gradient-to-r from-blue-500 to-cyan-500 hover:from-blue-600 hover:to-cyan-600",
      },
      purple: {
        outline: "border-purple-500/30 hover:bg-purple-500/10 text-purple-400",
        solid: "bg-gradient-to-r from-purple-500 to-pink-500 hover:from-purple-600 hover:to-pink-600",
      },
      green: {
        outline: "border-green-500/30 hover:bg-green-500/10 text-green-400",
        solid: "bg-gradient-to-r from-green-500 to-emerald-500 hover:from-green-600 hover:to-emerald-600",
      },
      red: {
        outline: "border-red-500/30 hover:bg-red-500/10 text-red-400",
        solid: "bg-gradient-to-r from-red-500 to-rose-500 hover:from-red-600 hover:to-rose-600",
      },
      cyan: {
        outline: "border-cyan-500/30 hover:bg-cyan-500/10 text-cyan-400",
        solid: "bg-gradient-to-r from-cyan-500 to-teal-500 hover:from-cyan-600 hover:to-teal-600",
      },
    };
    return colors[color];
  };

  return (
    <nav className={`sticky top-0 z-50 border-b ${
      mode === "dark" 
        ? "bg-black/80 backdrop-blur-md border-white/10" 
        : "bg-white/80 backdrop-blur-md border-black/10"
    }`}>
      <div className="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
        <div className="flex items-center justify-between h-16">
          {/* Logo */}
          <div className="flex items-center gap-2">
            <div className={`w-10 h-10 bg-gradient-to-br ${getColorClasses()} rounded-lg flex items-center justify-center`}>
              <span className={mode === "dark" ? "text-black" : "text-white"}>AN</span>
            </div>
            <span className={mode === "dark" ? "text-white" : "text-black"}>AdNest</span>
          </div>

          {/* Desktop Buttons */}
          <div className="hidden md:flex items-center gap-4">
            <Button
              variant="outline"
              className={getButtonColorClasses().outline}
              onClick={() => console.log("Post Ad")}
            >
              Post Ad
            </Button>
            <Button
              className={getButtonColorClasses().solid}
              onClick={onShowAds}
            >
              Show Ads
            </Button>
            <Button
              variant="outline"
              className={getButtonColorClasses().outline}
              onClick={onShowBlogs}
            >
              Show Blogs
            </Button>
            <button
              onClick={() => setIsMenuOpen(!isMenuOpen)}
              className={`p-2 rounded-lg transition-colors ${
                mode === "dark" ? "hover:bg-white/10" : "hover:bg-black/10"
              }`}
            >
              {isMenuOpen ? (
                <X className={`w-6 h-6 ${mode === "dark" ? "text-white" : "text-black"}`} />
              ) : (
                <Menu className={`w-6 h-6 ${mode === "dark" ? "text-white" : "text-black"}`} />
              )}
            </button>
          </div>

          {/* Mobile Hamburger */}
          <div className="md:hidden">
            <button
              onClick={() => setIsMenuOpen(!isMenuOpen)}
              className={`p-2 rounded-lg transition-colors ${
                mode === "dark" ? "hover:bg-white/10" : "hover:bg-black/10"
              }`}
            >
              {isMenuOpen ? (
                <X className={`w-6 h-6 ${mode === "dark" ? "text-white" : "text-black"}`} />
              ) : (
                <Menu className={`w-6 h-6 ${mode === "dark" ? "text-white" : "text-black"}`} />
              )}
            </button>
          </div>
        </div>

        {/* Mobile Buttons */}
        <div className="md:hidden pb-4 flex gap-2">
          <Button
            variant="outline"
            className={`flex-1 ${getButtonColorClasses().outline}`}
            onClick={() => console.log("Post Ad")}
          >
            Post Ad
          </Button>
          <Button
            className={`flex-1 ${getButtonColorClasses().solid}`}
            onClick={onShowAds}
          >
            Show Ads
          </Button>
          <Button
            variant="outline"
            className={`flex-1 ${getButtonColorClasses().outline}`}
            onClick={onShowBlogs}
          >
            Show Blogs
          </Button>
        </div>
      </div>

      {/* Hamburger Menu */}
      <AnimatePresence>
        {isMenuOpen && (
          <motion.div
            initial={{ opacity: 0, height: 0 }}
            animate={{ opacity: 1, height: "auto" }}
            exit={{ opacity: 0, height: 0 }}
            className={`border-t overflow-hidden ${
              mode === "dark" 
                ? "border-white/10 bg-black/95" 
                : "border-black/10 bg-white/95"
            }`}
          >
            <div className="max-w-7xl mx-auto px-4 py-4">
              {/* Theme Toggle */}
              <div className="mb-4 pb-4 border-b border-white/10">
                <button
                  onClick={() => setShowThemeOptions(!showThemeOptions)}
                  className={`flex items-center justify-between w-full px-4 py-3 rounded-lg transition-colors ${
                    mode === "dark" 
                      ? "text-white/80 hover:text-white hover:bg-white/5" 
                      : "text-black/80 hover:text-black hover:bg-black/5"
                  }`}
                >
                  <span className="flex items-center gap-2">
                    <Palette className="w-5 h-5" />
                    Theme Settings
                  </span>
                  <span className="text-sm opacity-60">
                    {mode === "dark" ? "Dark" : "Light"} • {colorThemes[color].name}
                  </span>
                </button>

                {showThemeOptions && (
                  <div className="mt-2 space-y-2 pl-4">
                    {/* Light/Dark Toggle */}
                    <div className="flex items-center gap-2 px-4 py-2">
                      <span className={mode === "dark" ? "text-white/60" : "text-black/60"}>Mode:</span>
                      <button
                        onClick={() => setMode("light")}
                        className={`p-2 rounded-lg transition-colors ${
                          mode === "light"
                            ? `bg-gradient-to-r ${getColorClasses()}`
                            : mode === "dark" 
                              ? "bg-white/10 hover:bg-white/20" 
                              : "bg-black/10 hover:bg-black/20"
                        }`}
                      >
                        <Sun className={`w-4 h-4 ${mode === "light" ? "text-white" : mode === "dark" ? "text-white/60" : "text-black/60"}`} />
                      </button>
                      <button
                        onClick={() => setMode("dark")}
                        className={`p-2 rounded-lg transition-colors ${
                          mode === "dark"
                            ? `bg-gradient-to-r ${getColorClasses()}`
                            : "bg-black/10 hover:bg-black/20"
                        }`}
                      >
                        <Moon className={`w-4 h-4 ${mode === "dark" ? "text-white" : "text-black/60"}`} />
                      </button>
                    </div>

                    {/* Color Options */}
                    <div className="px-4 py-2">
                      <span className={`block mb-2 ${mode === "dark" ? "text-white/60" : "text-black/60"}`}>
                        Color:
                      </span>
                      <div className="grid grid-cols-3 gap-2">
                        {(Object.keys(colorThemes) as Array<keyof typeof colorThemes>).map((themeKey) => {
                          const theme = colorThemes[themeKey];
                          const gradients = {
                            golden: "from-amber-400 to-orange-500",
                            blue: "from-blue-400 to-cyan-500",
                            purple: "from-purple-400 to-pink-500",
                            green: "from-green-400 to-emerald-500",
                            red: "from-red-400 to-rose-500",
                            cyan: "from-cyan-400 to-teal-500",
                          };
                          
                          return (
                            <button
                              key={themeKey}
                              onClick={() => setColor(themeKey)}
                              className={`p-3 rounded-lg bg-gradient-to-r ${gradients[themeKey]} relative transition-transform hover:scale-105 ${
                                color === themeKey ? "ring-2 ring-white ring-offset-2 ring-offset-black" : ""
                              }`}
                            >
                              <span className="text-white text-xs">{theme.name}</span>
                              {color === themeKey && (
                                <div className="absolute -top-1 -right-1 w-3 h-3 bg-white rounded-full" />
                              )}
                            </button>
                          );
                        })}
                      </div>
                    </div>
                  </div>
                )}
              </div>

              {/* Menu Items */}
              {menuItems.map((item, index) => (
                <motion.button
                  key={item.label}
                  initial={{ opacity: 0, x: -20 }}
                  animate={{ opacity: 1, x: 0 }}
                  transition={{ delay: index * 0.1 }}
                  onClick={() => {
                    item.onClick();
                    setIsMenuOpen(false);
                  }}
                  className={`block w-full text-left px-4 py-3 rounded-lg transition-colors ${
                    mode === "dark" 
                      ? "text-white/80 hover:text-white hover:bg-white/5" 
                      : "text-black/80 hover:text-black hover:bg-black/5"
                  }`}
                >
                  {item.label}
                </motion.button>
              ))}
            </div>
          </motion.div>
        )}
      </AnimatePresence>
    </nav>
  );
}