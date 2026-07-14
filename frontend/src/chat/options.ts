import { createChatClientOptions, fetchServerSentEvents } from "@tanstack/ai-react";
import { CHAT_CLIENT_ID, chatClientTools } from "../tools/client";
import {
  calculateToolDefinition,
  getTimeToolDefinition,
  getWeatherToolDefinition,
  lookupCustomerToolDefinition,
  lookupOrderToolDefinition,
} from "../tools/definitions";

export const createChatOptions = () => {
  return createChatClientOptions({
    id: CHAT_CLIENT_ID,
    connection: fetchServerSentEvents('http://localhost:80/api/ag-ui/chat'),
    forwardedProps: {
      model: 'Ornith-35B',
    },
    tools: [
      getWeatherToolDefinition,
      getTimeToolDefinition,
      calculateToolDefinition,
      lookupCustomerToolDefinition,
      lookupOrderToolDefinition,
      ...chatClientTools,
    ],
  });
}
