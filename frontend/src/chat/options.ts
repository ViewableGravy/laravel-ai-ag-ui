import { createChatClientOptions, fetchServerSentEvents } from "@tanstack/ai-react";
import { CHAT_CLIENT_ID, chatClientTools } from "../tools/client";
import { calculateToolDefinition, getTimeToolDefinition, getWeatherToolDefinition } from "../tools/definitions";


export const createChatOptions = () => {
  return createChatClientOptions({
    id: CHAT_CLIENT_ID,
    connection: fetchServerSentEvents('http://localhost:80/api/ag-ui/chat'),
    forwardedProps: {
      model: 'Qwen3.6-35B-A3B',
    },
    tools: [
      getWeatherToolDefinition,
      getTimeToolDefinition,
      calculateToolDefinition,
      ...chatClientTools,
    ],
  });
}