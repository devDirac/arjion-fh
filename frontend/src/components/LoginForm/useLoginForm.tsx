import { useState } from "react";
import * as Yup from "yup";
import { useFormik } from "formik";
import { useNavigate } from "react-router-dom";
import { useMaterialUIController } from "context";
import { useIntl } from "react-intl";

export const useLoginForm = () => {
  const intl = useIntl();
  const [controller] = useMaterialUIController();
  const { darkMode } = controller;
  const navigate = useNavigate();
  const [usuario, setUsuario] = useState("");
  const [password, setPassword] = useState("");
  const formik = useFormik({
    initialValues: {
      usuario: "",
      password: "",
    },
    onSubmit: async (values) => {},
    validationSchema: Yup.object({
      usuario: Yup.string().required(intl.formatMessage({ id: "input_validation_requerido" })),
      password: Yup.string().required(intl.formatMessage({ id: "input_validation_requerido" })),
    }),
  });

  const isValidUsuario =
    formik!.touched.usuario &&
    !formik!.errors.usuario &&
    formik!.values.usuario &&
    formik!.values.usuario !== "";

  const isValidPassword =
    formik!.touched.password &&
    !formik!.errors.password &&
    formik!.values.password &&
    formik!.values.password !== "";

  return {
    isValidPassword,
    isValidUsuario,
    formik,
    usuario,
    setUsuario,
    password,
    setPassword,
    navigate,
    darkMode,
    intl,
  };
};
