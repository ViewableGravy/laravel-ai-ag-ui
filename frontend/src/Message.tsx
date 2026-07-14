import type { UIMessage } from '@tanstack/ai-client';
import { memo } from 'react';

interface MessageProps {
  message: UIMessage;
}

function formatToolArguments(argumentsJson: string | undefined): string {
  if (!argumentsJson) {
    return '{}';
  }

  try {
    return JSON.stringify(JSON.parse(argumentsJson), null, 2);
  } catch {
    return argumentsJson;
  }
}

function MessageComponent({ message }: MessageProps) {
  return (
    <div className={`message ${message.role}`}>
      <div className="message-role">{message.role}</div>
      <div className="message-bubble">
        {message.parts.map((part, index) => {
          if (part.type === 'text') {
            return (
              <div key={index} style={{ whiteSpace: 'pre-wrap', wordBreak: 'break-word' }}>
                {part.content}
              </div>
            );
          }

          if (part.type === 'thinking') {
            return (
              <details key={index} className="thinking-details">
                <summary className="thinking-summary">🤔 Thinking...</summary>
                <div className="thinking-content">{part.content}</div>
              </details>
            );
          }

          if (part.type === 'tool-call') {
            return (
              <details key={index} className="tool-details">
                <summary className="tool-summary">🔧 Tool: {part.name}</summary>
                <div className="tool-content">
                  <div>
                    <strong>Arguments:</strong> {formatToolArguments(part.arguments)}
                  </div>
                  {part.output !== undefined && (
                    <div style={{ marginTop: 4 }}>
                      <strong>Result:</strong> {JSON.stringify(part.output, null, 2)}
                    </div>
                  )}
                </div>
              </details>
            );
          }

          return null;
        })}
      </div>
    </div>
  );
}

export const Message = memo(MessageComponent);
Message.displayName = 'Message';
