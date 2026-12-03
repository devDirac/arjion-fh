/**
=========================================================
* Material Dashboard 2 PRO React TS - v1.0.2
=========================================================

* Product Page: https://www.creative-tim.com/product/material-dashboard-2-pro-react-ts
* Copyright 2023 Creative Tim (https://www.creative-tim.com)

Coded by www.creative-tim.com

 =========================================================

* The above copyright notice and this permission notice shall be included in all copies or substantial portions of the Software.
*/

import { ReactNode } from "react";

// @mui material components
import Icon from "@mui/material/Icon";

// Material Dashboard 2 PRO React TS components
import MDBox from "components/MDBox";
import MDTypography from "components/MDTypography";

// Timeline context
import { useTimeline } from "examples/Timeline/context";

// Custom styles for the TimelineItem
import timelineItem from "examples/Timeline/TimelineItem/styles";
import { Divider, Grid, Typography } from "@mui/material";

interface Props {
  color?: string;
  name?: string;
  icon: ReactNode;
  title?: string;
  dateTime: string;
  description?: ReactNode;
  lastItem?: boolean;
  firstItem?: boolean;
  position?: "left" | "right";
  [key: string]: any;
}

function TimelineItem({
  color,
  name,
  icon,
  title,
  dateTime,
  description,
  lastItem,
  firstItem,
  position = "left",
}: Props) {
  const isDark = useTimeline();

  return (
    <MDBox
      position="relative"
      minHeight="120px"
      display="flex"
      justifyContent={position === "left" ? "flex-start" : "flex-end"}
      mb={0}
    >
      <MDBox
        position="absolute"
        left="50%"
        top="0"
        height={lastItem ? "100%" : "100%"}
        width="8px"
        bgColor={color}
        sx={{ transform: "translateX(-50%)" }}
        zIndex={1}
      />

      <MDBox
        position="absolute"
        left="50%"
        bottom="0"
        width="25px"
        height="25px"
        borderRadius="50%"
        bgColor={color}
        sx={{ transform: "translateX(-50%)" }}
        zIndex={2}
      >
        <MDBox
          position="absolute"
          top="50%"
          left={position === "left" ? "auto" : "calc(50% + 15px)"}
          right={position === "left" ? "calc(50% + 15px)" : "auto"}
          width="0"
          height="0"
          sx={{
            transform: "translateY(-50%)",
            borderTop: "10px solid transparent",
            borderBottom: "10px solid transparent",
            ...(position === "left"
              ? { borderRight: `10px solid`, borderRightColor: `${color}` }
              : { borderLeft: `10px solid`, borderLeftColor: `${color}` }),
          }}
          zIndex={2}
        />
        <MDBox
          position="absolute"
          top="50%"
          left="50%"
          width="10px"
          height="10px"
          borderRadius="50%"
          bgColor="#fff"
          sx={{
            transform: "translate(-50%, -50%)",
            boxShadow: "-2px 2px 6px -1px rgba(0,0,0,0.85)",
          }}
          zIndex={3}
        />
      </MDBox>

      {!lastItem && (
        <MDBox
          position="absolute"
          left="50%"
          top="calc(50% + 6px)"
          height="calc(50% - 6px)"
          width="4px"
          bgcolor="grey.300"
          sx={{ transform: "translateX(-50%)" }}
          zIndex={1}
        />
      )}

      <MDBox width="45%" textAlign={position === "left" ? "right" : "left"} mt={7}>
        <Grid container spacing={2} style={{ textAlign: position === "left" ? "left" : "right" }}>
          {position === "left" && (
            <Grid item xs={3}>
              <MDBox
                position="relative"
                display="flex"
                justifyContent="center"
                alignItems="center"
                bgColor={color}
                color="white"
                width="4rem"
                height="4rem"
                borderRadius="50%"
                zIndex={3}
                flexShrink={0}
              >
                <MDBox
                  display="flex"
                  justifyContent="center"
                  alignItems="center"
                  width="2.5rem"
                  height="2.5rem"
                  borderRadius="50%"
                  bgColor="#fff"
                  sx={{ boxShadow: "-2px 2px 6px -1px rgba(0,0,0,0.85)" }}
                  zIndex={4}
                >
                  <Icon sx={{ color: `${color}` }} fontSize="large">
                    {icon}
                  </Icon>
                </MDBox>
              </MDBox>
            </Grid>
          )}
          <Grid item xs={9}>
            <Typography variant="h6" gutterBottom sx={{ display: "block" }}>
              {title}
            </Typography>
            <Divider
              sx={{
                mt: 0,
                mb: 1,
                borderStyle: "dashed",
                borderColor: "grey.700",
                borderBottomWidth: 2,
              }}
            />
            <Typography variant="caption" gutterBottom sx={{ display: "block" }}>
              {description}
            </Typography>
            <Typography variant="caption" gutterBottom sx={{ display: "block" }}>
              {dateTime}
            </Typography>
          </Grid>
          {position === "right" && (
            <Grid item xs={3}>
              <MDBox
                position="relative"
                display="flex"
                justifyContent="center"
                alignItems="center"
                bgColor={color}
                color="white"
                width="4rem"
                height="4rem"
                borderRadius="50%"
                zIndex={3}
                flexShrink={0}
              >
                <MDBox
                  display="flex"
                  justifyContent="center"
                  alignItems="center"
                  width="2.5rem"
                  height="2.5rem"
                  borderRadius="50%"
                  bgColor="#fff"
                  sx={{ boxShadow: "-2px 2px 6px -1px rgba(0,0,0,0.85)" }}
                  zIndex={4}
                >
                  <Icon sx={{ color: `${color}` }} fontSize="large">
                    {icon}
                  </Icon>
                </MDBox>
              </MDBox>
            </Grid>
          )}
        </Grid>
      </MDBox>
    </MDBox>
  );
}

TimelineItem.defaultProps = {
  color: "info",
  lastItem: false,
  description: "",
};

export default TimelineItem;
