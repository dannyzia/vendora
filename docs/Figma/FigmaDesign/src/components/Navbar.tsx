import { useState } from "react";
import { Menu, X, Sun, Moon, Palette, Sparkles } from "lucide-react";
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
        outline: "border-amber-500/30 hover:bg-amber-500/10 text-amber-400 hover:border-amber-400/50",
        solid: "bg-gradient-to-r from-amber-500 to-orange-500 hover:from-amber-600 hover:to-orange-600 shadow-lg shadow-amber-500/20 hover:shadow-amber-500/40",
      },
      blue: {
        outline: "border-blue-500/30 hover:bg-blue-500/10 text-blue-400 hover:border-blue-400/50",
        solid: "bg-gradient-to-r from-blue-500 to-cyan-500 hover:from-blue-600 hover:to-cyan-600 shadow-lg shadow-blue-500/20 hover:shadow-blue-500/40",
      },
      purple: {
        outline: "border-purple-500/30 hover:bg-purple-500/10 text-purple-400 hover:border-purple-400/50",
        solid: "bg-gradient-to-r from-purple-500 to-pink-500 hover:from-purple-600 hover:to-pink-600 shadow-lg shadow-purple-500/20 hover:shadow-purple-500/40",
      },
      green: {
        outline: "border-green-500/30 hover:bg-green-500/10 text-green-400 hover:border-green-400/50",
        solid: "bg-gradient-to-r from-green-500 to-emerald-500 hover:from-green-600 hover:to-emerald-600 shadow-lg shadow-green-500/20 hover:shadow-green-500/40",
      },
      red: {
        outline: "border-red-500/30 hover:bg-red-500/10 text-red-400 hover:border-red-400/50",
        solid: "bg-gradient-to-r from-red-500 to-rose-500 hover:from-red-600 hover:to-rose-600 shadow-lg shadow-red-500/20 hover:shadow-red-500/40",
      },
      cyan: {
        outline: "border-cyan-500/30 hover:bg-cyan-500/10 text-cyan-400 hover:border-cyan-400/50",
        solid: "bg-gradient-to-r from-cyan-500 to-teal-500 hover:from-cyan-600 hover:to-teal-600 shadow-lg shadow-cyan-500/20 hover:shadow-cyan-500/40",
      },
    };
    return colors[color];
  };

  return (
    <nav className={`fixed top-0 left-0 right-0 z-50 ${
      mode === "dark" 
        ? "glass" 
        : "glass-light"
    } transition-all duration-300`}>
      <div className="max-w-7xl mx-auto px-6 sm:px-8 lg:px-12">
        <div className="flex items-center justify-between h-20">
          {/* Logo */}
          <motion.div 
            className="flex items-center gap-3"
            whileHover={{ scale: 1.05 }}
            transition={{ type: "spring", stiffness: 400 }}
          >
            <div className={`w-12 h-12 bg-gradient-to-br ${getColorClasses()} rounded-2xl flex items-center justify-center shadow-lg relative overflow-hidden group`}>
              <span className={`${mode === "dark" ? "text-white" : "text-white"} z-10 relative tracking-tight`}>AN</span>
              <Sparkles className="absolute w-4 h-4 top-1 right-1 text-white/50 opacity-0 group-hover:opacity-100 transition-opacity" />
            </div>
            <span className={`${mode === "dark" ? "text-white" : "text-black"} tracking-tight`}>AdNest</span>
          </motion.div>

          {/* Desktop Buttons */}
          <div className="hidden md:flex items-center gap-3">
            <motion.div whileHover={{ scale: 1.02 }} whileTap={{ scale: 0.98 }}>
              <Button
                variant="outline"
                className={`${getButtonColorClasses().outline} transition-all duration-300 rounded-xl`}
                onClick={() => console.log("Post Ad")}
              >
                Post Ad
              </Button>
            </motion.div>
            <motion.div whileHover={{ scale: 1.02 }} whileTap={{ scale: 0.98 }}>
              <Button
                className={`${getButtonColorClasses().solid} transition-all duration-300 rounded-xl text-white`}
                onClick={onShowAds}
              >
                Show Ads
              </Button>
            </motion.div>
            <motion.div whileHover={{ scale: 1.02 }} whileTap={{ scale: 0.98 }}>
              <Button
                variant="outline"
                className={`${getButtonColorClasses().outline} transition-all duration-300 rounded-xl`}
                onClick={onShowBlogs}
              >
                Show Blogs
              </Button>
            </motion.div>
            <motion.button
              whileHover={{ scale: 1.1, rotate: 90 }}
              whileTap={{ scale: 0.9 }}
              onClick={() => setIsMenuOpen(!isMenuOpen)}
              className={`p-3 rounded-xl transition-all duration-300 ${
                mode === "dark" ? "hover:bg-white/10" : "hover:bg-black/10"
              }`}
            >
              {isMenuOpen ? (
                <X className={`w-6 h-6 ${mode === "dark" ? "text-white" : "text-black"}`} />
              ) : (
                <Menu className={`w-6 h-6 ${mode === "dark" ? "text-white" : "text-black"}`} />
              )}
            </motion.button>
          </div>

          {/* Mobile Hamburger */}
          <div className="md:hidden">
            <motion.button
              whileHover={{ scale: 1.1 }}
              whileTap={{ scale: 0.9 }}
              onClick={() => setIsMenuOpen(!isMenuOpen)}
              className={`p-3 rounded-xl transition-all duration-300 ${
                mode === "dark" ? "hover:bg-white/10" : "hover:bg-black/10"
              }`}
            >
              {isMenuOpen ? (
                <X className={`w-6 h-6 ${mode === "dark" ? "text-white" : "text-black"}`} />
              ) : (
                <Menu className={`w-6 h-6 ${mode === "dark" ? "text-white" : "text-black"}`} />
              )}
            </motion.button>
          </div>
        </div>

        {/* Mobile Buttons */}
        <div className="md:hidden pb-4 flex gap-2">
          <Button
            variant="outline"
            className={`flex-1 ${getButtonColorClasses().outline} rounded-xl`}
            onClick={() => console.log("Post Ad")}
          >
            Post Ad
          </Button>
          <Button
            className={`flex-1 ${getButtonColorClasses().solid} rounded-xl text-white`}
            onClick={onShowAds}
          >
            Ads
          </Button>
          <Button
            variant="outline"
            className={`flex-1 ${getButtonColorClasses().outline} rounded-xl`}
            onClick={onShowBlogs}
          >
            Blogs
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
            transition={{ duration: 0.3 }}
            className={`border-t overflow-hidden ${
              mode === "dark" 
                ? "border-white/10 bg-black/95 backdrop-blur-xl" 
                : "border-black/10 bg-white/95 backdrop-blur-xl"
            }`}
          >
            <div className="max-w-7xl mx-auto px-6 py-6">
              {/* Theme Toggle */}
              <div className={`mb-6 pb-6 border-b ${mode === "dark" ? "border-white/10" : "border-black/10"}`}>
                <motion.button
                  whileHover={{ x: 5 }}
                  onClick={() => setShowThemeOptions(!showThemeOptions)}
                  className={`flex items-center justify-between w-full px-5 py-4 rounded-xl transition-all duration-300 ${
                    mode === "dark" 
                      ? "text-white/80 hover:text-white hover:bg-white/5" 
                      : "text-black/80 hover:text-black hover:bg-black/5"
                  }`}
                >
                  <span className="flex items-center gap-3">
                    <Palette className="w-5 h-5" />
                    Theme Settings
                  </span>
                  <span className={`text-sm px-3 py-1 rounded-full ${mode === "dark" ? "bg-white/10" : "bg-black/10"}`}>
                    {mode === "dark" ? "Dark" : "Light"} • {colorThemes[color].name}
                  </span>
                </motion.button>

                <AnimatePresence>
                  {showThemeOptions && (
                    <motion.div 
                      initial={{ opacity: 0, y: -10 }}
                      animate={{ opacity: 1, y: 0 }}
                      exit={{ opacity: 0, y: -10 }}
                      className="mt-4 space-y-4 pl-4"
                    >
                      {/* Light/Dark Toggle */}
                      <div className="flex items-center gap-3 px-5 py-3">
                        <span className={mode === "dark" ? "text-white/60" : "text-black/60"}>Mode:</span>
                        <div className="flex gap-2">
                          <motion.button
                            whileHover={{ scale: 1.1 }}
                            whileTap={{ scale: 0.9 }}
                            onClick={() => setMode("light")}
                            className={`p-3 rounded-xl transition-all duration-300 ${
                              mode === "light"
                                ? `bg-gradient-to-r ${getColorClasses()} shadow-lg`
                                : mode === "dark" 
                                  ? "bg-white/10 hover:bg-white/20" 
                                  : "bg-black/10 hover:bg-black/20"
                            }`}
                          >
                            <Sun className={`w-5 h-5 ${mode === "light" ? "text-white" : mode === "dark" ? "text-white/60" : "text-black/60"}`} />
                          </motion.button>
                          <motion.button
                            whileHover={{ scale: 1.1 }}
                            whileTap={{ scale: 0.9 }}
                            onClick={() => setMode("dark")}
                            className={`p-3 rounded-xl transition-all duration-300 ${
                              mode === "dark"
                                ? `bg-gradient-to-r ${getColorClasses()} shadow-lg`
                                : "bg-black/10 hover:bg-black/20"
                            }`}
                          >
                            <Moon className={`w-5 h-5 ${mode === "dark" ? "text-white" : "text-black/60"}`} />
                          </motion.button>
                        </div>
                      </div>

                      {/* Color Options */}
                      <div className="px-5 py-3">
                        <span className={`block mb-3 ${mode === "dark" ? "text-white/60" : "text-black/60"}`}>
                          Color:
                        </span>
                        <div className="grid grid-cols-2 sm:grid-cols-3 gap-3">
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
                              <motion.button
                                key={themeKey}
                                whileHover={{ scale: 1.05 }}
                                whileTap={{ scale: 0.95 }}
                                onClick={() => setColor(themeKey)}
                                className={`p-4 rounded-xl bg-gradient-to-r ${gradients[themeKey]} relative transition-all duration-300 ${
                                  color === themeKey ? "ring-2 ring-white ring-offset-2 ring-offset-black shadow-xl" : "shadow-lg"
                                }`}
                              >
                                <span className="text-white text-sm drop-shadow-lg">{theme.name}</span>
                                {color === themeKey && (
                                  <motion.div 
                                    layoutId="activeTheme"
                                    className="absolute -top-1 -right-1 w-4 h-4 bg-white rounded-full shadow-lg"
                                    transition={{ type: "spring", stiffness: 500, damping: 30 }}
                                  />
                                )}
                              </motion.button>
                            );
                          })}
                        </div>
                      </div>
                    </motion.div>
                  )}
                </AnimatePresence>
              </div>

              {/* Menu Items */}
              {menuItems.map((item, index) => (
                <motion.button
                  key={item.label}
                  initial={{ opacity: 0, x: -20 }}
                  animate={{ opacity: 1, x: 0 }}
                  transition={{ delay: index * 0.1 }}
                  whileHover={{ x: 5 }}
                  onClick={() => {
                    item.onClick();
                    setIsMenuOpen(false);
                  }}
                  className={`block w-full text-left px-5 py-4 rounded-xl transition-all duration-300 ${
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
