import { createContext, useContext, useState, useEffect, ReactNode } from "react";

type ThemeMode = "light" | "dark";
type ColorTheme = "golden" | "blue" | "purple" | "green" | "red" | "cyan";

interface ThemeContextType {
  mode: ThemeMode;
  color: ColorTheme;
  setMode: (mode: ThemeMode) => void;
  setColor: (color: ColorTheme) => void;
}

const ThemeContext = createContext<ThemeContextType | undefined>(undefined);

export const colorThemes = {
  golden: {
    name: "Golden",
    primary: "amber-500",
    secondary: "orange-500",
    light: "amber-400",
  },
  blue: {
    name: "Ocean Blue",
    primary: "blue-500",
    secondary: "cyan-500",
    light: "blue-400",
  },
  purple: {
    name: "Royal Purple",
    primary: "purple-500",
    secondary: "pink-500",
    light: "purple-400",
  },
  green: {
    name: "Forest Green",
    primary: "green-500",
    secondary: "emerald-500",
    light: "green-400",
  },
  red: {
    name: "Crimson Red",
    primary: "red-500",
    secondary: "rose-500",
    light: "red-400",
  },
  cyan: {
    name: "Electric Cyan",
    primary: "cyan-500",
    secondary: "teal-500",
    light: "cyan-400",
  },
};

export function ThemeProvider({ children }: { children: ReactNode }) {
  const [mode, setMode] = useState<ThemeMode>("dark");
  const [color, setColor] = useState<ColorTheme>("golden");

  useEffect(() => {
    const savedMode = localStorage.getItem("themeMode") as ThemeMode;
    const savedColor = localStorage.getItem("colorTheme") as ColorTheme;
    if (savedMode) setMode(savedMode);
    if (savedColor) setColor(savedColor);
  }, []);

  useEffect(() => {
    localStorage.setItem("themeMode", mode);
    document.documentElement.setAttribute("data-theme", mode);
  }, [mode]);

  useEffect(() => {
    localStorage.setItem("colorTheme", color);
    document.documentElement.setAttribute("data-color", color);
  }, [color]);

  return (
    <ThemeContext.Provider value={{ mode, color, setMode, setColor }}>
      {children}
    </ThemeContext.Provider>
  );
}

export function useTheme() {
  const context = useContext(ThemeContext);
  if (context === undefined) {
    throw new Error("useTheme must be used within a ThemeProvider");
  }
  return context;
}
