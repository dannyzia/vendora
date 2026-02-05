import { useTheme } from "../context/ThemeContext";

export function useThemeColors() {
  const { mode, color } = useTheme();

  const getColorClasses = () => {
    const colors = {
      golden: {
        gradient: "from-amber-400 to-orange-500",
        gradientFull: "from-amber-500 to-orange-500",
        text: "text-amber-400",
        textLight: "text-amber-300",
        bg: "bg-amber-500/20",
        border: "border-amber-500/30",
        hover: "hover:bg-amber-500/10",
      },
      blue: {
        gradient: "from-blue-400 to-cyan-500",
        gradientFull: "from-blue-500 to-cyan-500",
        text: "text-blue-400",
        textLight: "text-blue-300",
        bg: "bg-blue-500/20",
        border: "border-blue-500/30",
        hover: "hover:bg-blue-500/10",
      },
      purple: {
        gradient: "from-purple-400 to-pink-500",
        gradientFull: "from-purple-500 to-pink-500",
        text: "text-purple-400",
        textLight: "text-purple-300",
        bg: "bg-purple-500/20",
        border: "border-purple-500/30",
        hover: "hover:bg-purple-500/10",
      },
      green: {
        gradient: "from-green-400 to-emerald-500",
        gradientFull: "from-green-500 to-emerald-500",
        text: "text-green-400",
        textLight: "text-green-300",
        bg: "bg-green-500/20",
        border: "border-green-500/30",
        hover: "hover:bg-green-500/10",
      },
      red: {
        gradient: "from-red-400 to-rose-500",
        gradientFull: "from-red-500 to-rose-500",
        text: "text-red-400",
        textLight: "text-red-300",
        bg: "bg-red-500/20",
        border: "border-red-500/30",
        hover: "hover:bg-red-500/10",
      },
      cyan: {
        gradient: "from-cyan-400 to-teal-500",
        gradientFull: "from-cyan-500 to-teal-500",
        text: "text-cyan-400",
        textLight: "text-cyan-300",
        bg: "bg-cyan-500/20",
        border: "border-cyan-500/30",
        hover: "hover:bg-cyan-500/10",
      },
    };

    return colors[color];
  };

  const getTextColor = (opacity?: string) => {
    if (mode === "dark") {
      return opacity ? `text-white/${opacity}` : "text-white";
    }
    return opacity ? `text-black/${opacity}` : "text-black";
  };

  const getBgColor = (opacity?: string) => {
    if (mode === "dark") {
      return opacity ? `bg-white/${opacity}` : "bg-white/10";
    }
    return opacity ? `bg-black/${opacity}` : "bg-black/10";
  };

  const getBorderColor = (opacity?: string) => {
    if (mode === "dark") {
      return opacity ? `border-white/${opacity}` : "border-white/10";
    }
    return opacity ? `border-black/${opacity}` : "border-black/10";
  };

  return {
    mode,
    color,
    colors: getColorClasses(),
    getTextColor,
    getBgColor,
    getBorderColor,
  };
}
