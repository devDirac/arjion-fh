import { useState } from "react";
import * as Yup from "yup";
import { useFormik } from "formik";
import { useNavigate } from "react-router-dom";
import { useMaterialUIController } from "context";
import { useIntl } from "react-intl";

export const usePasswordRecover = () => {
  const intl = useIntl();
  const [controller] = useMaterialUIController();
  const { darkMode } = controller;
  const navigate = useNavigate();
  const [correo, setCorreo] = useState("");
  const formik = useFormik({
    initialValues: {
      correo: "",
    },
    onSubmit: async (values) => {},
    validationSchema: Yup.object({
      correo: Yup.string().required(intl.formatMessage({ id: "input_validation_requerido" })),
    }),
  });

  const isValidCorreo =
    formik!.touched.correo &&
    !formik!.errors.correo &&
    formik!.values.correo &&
    formik!.values.correo !== "";

  return {
    isValidCorreo,
    formik,
    correo,
    setCorreo,
    navigate,
    darkMode,
    intl,
  };
};
