import { defineConfig, globalIgnores } from "eslint/config";
import nextVitals from "eslint-config-next/core-web-vitals";

export default defineConfig([
  ...nextVitals,
  { rules: { "react/react-in-jsx-scope": "off", "@next/next/no-img-element": "off" } },
  globalIgnores([".next/**", "build/**", "deploy/**", "next-env.d.ts"]),
]);
