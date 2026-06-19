import { clientTools } from '@tanstack/ai-client';
import { alertToolDefinition } from './definitions';

/**
 * Module-scoped client tool registrations. Keeping these outside the React
 * tree ensures TanStack ChatClient always receives stable tool instances on
 * first construction (useChat only reads tools at client init).
 */
export const chatClientTools = clientTools(
  alertToolDefinition.client(({ message }) => {
    console.log('alertToolDefinition.client', message);
    alert(message);
    return { shown: true };
  }),
);

/** Bump when client tool wiring changes so useChat gets a fresh client id. */
export const CHAT_CLIENT_ID = 'ag-ui-chat-client-tools-v1';
