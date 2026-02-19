import { z } from "zod";

export const createRequestSchema = z.object({
  clientName: z.string().trim().min(1, "clientName is required"),
  phone: z.string().trim().min(1, "phone is required"),
  address: z.string().trim().min(1, "address is required"),
  problemText: z.string().trim().min(1, "problemText is required"),
});
