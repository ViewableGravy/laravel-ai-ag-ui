import { toolDefinition } from '@tanstack/ai';
import { z } from 'zod';

// ── Backend tools (type-safe definitions, no client implementation) ──

export const getWeatherToolDefinition = toolDefinition({
  name: 'get_weather',
  description: 'Get the current weather for a given location',
  inputSchema: z.object({
    location: z.string().describe('The city and country, e.g. Tokyo, Japan'),
  }),
  outputSchema: z.object({
    location: z.string(),
    temperature: z.number(),
    unit: z.string(),
    condition: z.string(),
    humidity: z.number(),
  }),
});

export const getTimeToolDefinition = toolDefinition({
  name: 'get_time',
  description: 'Get the current time for a given timezone',
  inputSchema: z.object({
    timezone: z
      .string()
      .describe('Timezone name like UTC or America/New_York')
      .default('UTC'),
  }),
  outputSchema: z.object({
    timezone: z.string(),
    time: z.string(),
    date: z.string(),
    day_of_week: z.string(),
  }),
});

export const calculateToolDefinition = toolDefinition({
  name: 'calculate',
  description: 'Evaluate a mathematical expression',
  inputSchema: z.object({
    expression: z.string().describe('Math expression like "15 * 23"'),
  }),
  outputSchema: z.object({
    expression: z.string(),
    result: z.number(),
  }),
});

export const lookupCustomerToolDefinition = toolDefinition({
  name: 'lookup_customer',
  description: 'Look up a customer profile from a simulated remote service',
  inputSchema: z.object({
    customer_id: z.string().describe('Customer identifier, e.g. CUST-42'),
  }),
  outputSchema: z.object({
    customer_id: z.string(),
    name: z.string(),
    tier: z.string(),
    active: z.boolean(),
  }),
});

export const lookupOrderToolDefinition = toolDefinition({
  name: 'lookup_order',
  description: 'Look up an order from a simulated remote service',
  inputSchema: z.object({
    order_id: z.string().describe('Order identifier, e.g. ORD-99'),
  }),
  outputSchema: z.object({
    order_id: z.string(),
    status: z.string(),
    item_count: z.number(),
    total: z.number(),
    currency: z.string(),
  }),
});

// ── Client-side tool (executed in the browser) ──

export const alertToolDefinition = toolDefinition({
  name: 'alert',
  description: 'Trigger an alert dialog in the user\'s browser with a message',
  inputSchema: z.object({
    message: z.string().describe('The message to display in the alert dialog'),
  }),
  outputSchema: z.object({
    shown: z.boolean(),
  }),
});
