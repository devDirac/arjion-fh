// @mui material components
import { Theme } from "@mui/material/styles";

function timelineItem(theme: Theme, ownerState: any) {
  const { borders, palette } = theme;
  const { lastItem, isDark, color } = ownerState;
  const paletteColor = (palette as any)[color]?.main || palette.grey[400];

  const { borderWidth, borderColor } = borders;

  return {
    "&:after": {
      ...(!lastItem && { content: "''" }),
      position: "absolute",
      top: "0",
      left: "50%",
      transform: "translateX(-50%)",
      height: "100%",
      borderRight: `${borderWidth[2]} solid ${paletteColor}`,
    },
    "&:before": {
      ...(!lastItem && { content: '""' }),
      position: "absolute",
      left: "50%",
      bottom: "0",
      transform: "translateX(-50%)",
      width: "10px",
      height: "10px",
      borderRadius: "50%",
      backgroundColor: paletteColor,
      zIndex: 4,
    },
  };
}

export default timelineItem;
