import { OpenRouter } from '@openrouter/sdk';
import { createInterface } from 'node:readline/promises';
import { stdin, stdout } from 'node:process';

const apiKey = process.env.OPENROUTER_API_KEY;
const apiBase = 'https://openrouter.ai/api/v1';

if (!apiKey) {
  throw new Error('OPENROUTER_API_KEY is missing. Load it from the project env file.');
}

async function getJson(path) {
  const response = await fetch(`${apiBase}${path}`, {
    headers: { Authorization: `Bearer ${apiKey}` },
  });
  const body = await response.json().catch(() => ({}));
  return { response, body };
}

function errorMessage(body) {
  return body?.error?.message ?? body?.message ?? 'No error message was returned.';
}

function handleUnauthorized(body) {
  const message = errorMessage(body);
  if (/maximum.{0,30}key.{0,30}lifetime|key.{0,30}lifetime.{0,30}maximum/i.test(message)) {
    console.error(`OpenRouter rejected the key: ${message}`);
  } else {
    console.error(`The newly issued key was rejected as expired or revoked (401): ${message}`);
    console.error('Stopping without starting another OAuth flow.');
  }
  process.exitCode = 1;
}

async function checkBalance() {
  const { response, body } = await getJson('/credits');
  if (response.status === 401) {
    handleUnauthorized(body);
    return null;
  }
  if (response.ok) {
    const balance = Number(body?.data?.total_credits) - Number(body?.data?.total_usage);
    if (!Number.isFinite(balance)) throw new Error('Credits response did not contain a valid balance.');
    console.log(`Account balance: $${balance.toFixed(6)}`);
    if (balance <= 0) {
      console.log('Balance is zero; no paid chat request was sent. Add credits before continuing.');
    }
    return { balance };
  }

  const { response: keyResponse, body: keyBody } = await getJson('/key');
  if (keyResponse.status === 401) {
    handleUnauthorized(keyBody);
    return null;
  }
  if (!keyResponse.ok) {
    throw new Error(`Credits and key endpoints failed (HTTP ${response.status}, HTTP ${keyResponse.status}).`);
  }
  const remaining = keyBody?.data?.limit_remaining;
  console.log(`Account balance unavailable; this key's remaining spend limit: ${remaining ?? 'not reported'}`);
  return { balance: null };
}

async function getRecommendation() {
  const { response, body } = await getJson('/models');
  if (response.status === 401) {
    handleUnauthorized(body);
    return null;
  }
  if (!response.ok) throw new Error(`Model catalog request failed (HTTP ${response.status}).`);

  const candidates = (body?.data ?? [])
    .filter((model) => {
      const prompt = Number(model?.pricing?.prompt);
      const completion = Number(model?.pricing?.completion);
      return model?.id !== 'openrouter/auto'
        && model?.architecture?.output_modalities?.includes('text')
        && Number.isFinite(prompt)
        && Number.isFinite(completion)
        && prompt > 0
        && completion > 0;
    })
    .sort((a, b) => (
      Number(a.pricing.prompt) + Number(a.pricing.completion)
      - Number(b.pricing.prompt) - Number(b.pricing.completion)
    ));

  if (candidates.length === 0) {
    throw new Error('The live model list contained no priced text models to recommend.');
  }
  return candidates[0];
}

async function getFreeModels() {
  const { response, body } = await getJson('/models');
  if (response.status === 401) {
    handleUnauthorized(body);
    return [];
  }
  if (!response.ok) throw new Error(`Model catalog request failed (HTTP ${response.status}).`);

  const freeModels = (body?.data ?? []).filter((model) => {
    if (model?.id === 'openrouter/free') return true;
    return model?.architecture?.output_modalities?.includes('text')
      && model?.id?.endsWith(':free')
      && Number(model?.pricing?.prompt) === 0
      && Number(model?.pricing?.completion) === 0;
  });
  const preferred = freeModels.find((model) => model.id === 'openrouter/free');
  return preferred
    ? [preferred, ...freeModels.filter((model) => model.id !== preferred.id)]
    : freeModels;
}

function printRecommendation(model) {
  const inputPerMillion = Number(model.pricing.prompt) * 1_000_000;
  const outputPerMillion = Number(model.pricing.completion) * 1_000_000;
  console.log(`Recommended low-cost chat model: ${model.id}`);
  console.log(`Live price: $${inputPerMillion.toPrecision(6)} / million input tokens; $${outputPerMillion.toPrecision(6)} / million output tokens.`);
  console.log(`At those rates, $10 buys about ${(10 / inputPerMillion).toPrecision(4)} million input tokens or ${(10 / outputPerMillion).toPrecision(4)} million output tokens (not a mixed input/output estimate).`);
}

async function chat() {
  const recommendation = await getRecommendation();
  if (process.exitCode) return;
  printRecommendation(recommendation);

  const client = new OpenRouter({ apiKey });
  try {
    const result = await client.chat.send({
      chatRequest: {
        model: 'openrouter/auto',
        messages: [{
          role: 'user',
          content: 'Reply in exactly one short line: how can AI help a wheat and flour trading ERP?',
        }],
        maxTokens: 300,
        stream: false,
      },
    }, { retries: { strategy: 'none' } });

    console.log(`Served by: ${result.model}`);
    console.log(`Reply: ${result.choices[0]?.message?.content ?? '(no text returned)'}`);
    if (result.usage?.cost == null) {
      console.log('Charge: not included in the response.');
    } else {
      console.log(`Charge: $${result.usage.cost}`);
    }
  } catch (error) {
    const status = error?.statusCode;
    let body = {};
    try {
      body = JSON.parse(error?.body ?? '{}');
    } catch {
      body = {};
    }

    if (status === 401) {
      handleUnauthorized(body);
      return;
    }
    if (status === 402) {
      const apiError = body?.error ?? {};
      if (apiError?.metadata?.limit_source === 'openrouter_credits') {
        console.error('Paid request was not retried. Add account credits at https://openrouter.ai/settings/credits.');
      } else {
        console.error(`Paid request was not retried. ${apiError?.metadata?.remedy_hint ?? apiError?.message ?? error.message}`);
      }
      return;
    }
    throw error;
  }
}

function parseSdkError(error) {
  try {
    return JSON.parse(error?.body ?? '{}');
  } catch {
    return {};
  }
}

async function sendFreeChat(client, model) {
  try {
    const result = await requestFreeChat(client, model, [{
      role: 'user',
      content: 'Reply in exactly one short line: how can AI help a wheat and flour trading ERP?',
    }]);

    console.log(`Free model requested: ${model}`);
    console.log(`Served by: ${result.model}`);
    console.log(`Reply: ${result.choices[0]?.message?.content ?? '(no text returned)'}`);
    console.log(result.usage?.cost == null
      ? 'Charge: not included in the response.'
      : `Charge: $${result.usage.cost}`);
    return true;
  } catch (error) {
    const body = parseSdkError(error);
    const apiError = body?.error ?? {};

    if (error?.statusCode === 429) {
      console.error(`Free model request returned HTTP 429; limit_source: ${apiError?.metadata?.limit_source ?? 'not reported'}; remedy_hint: ${apiError?.metadata?.remedy_hint ?? apiError?.message ?? 'not provided'}`);
      return false;
    }
    if (error?.statusCode === 401) {
      handleUnauthorized(body);
      return true;
    }
    if (error?.statusCode === 402) {
      if (apiError?.metadata?.limit_source === 'openrouter_credits') {
        console.error('The free-model request returned HTTP 402; add credits at https://openrouter.ai/settings/credits.');
      } else {
        console.error(`The free-model request returned HTTP 402. ${apiError?.metadata?.remedy_hint ?? apiError?.message ?? error.message}`);
      }
      return true;
    }
    throw error;
  }
}

function requestFreeChat(client, model, messages) {
  return client.chat.send({
    chatRequest: {
      model,
      messages,
      maxTokens: 300,
      stream: false,
    },
  }, { retries: { strategy: 'none' } });
}

function messageText(message) {
  if (typeof message?.content === 'string') return message.content;
  if (Array.isArray(message?.content)) {
    return message.content
      .map((part) => typeof part?.text === 'string' ? part.text : '')
      .join('');
  }
  return '';
}

async function freeCli() {
  const models = await getFreeModels();
  if (process.exitCode) return;
  if (models.length === 0) {
    console.log('No free text-chat model is currently listed in the live catalog.');
    return;
  }

  const client = new OpenRouter({ apiKey });
  const alternatives = models.filter((model) => model.id !== models[0].id);
  let selectedModel = models[0].id;
  const messages = [];
  const terminal = createInterface({ input: stdin, output: stdout });
  const showPrompt = () => {
    if (!terminal.closed) terminal.prompt();
  };

  console.log(`Free chat ready (${selectedModel}). Type /exit to quit.`);
  terminal.setPrompt('You> ');
  showPrompt();
  try {
    for await (const prompt of terminal) {
      const content = prompt.trim();
      if (content === '/exit' || content === '/quit') break;
      if (!content) {
        showPrompt();
        continue;
      }

      const turnMessages = [...messages, { role: 'user', content }];
      let result;
      try {
        result = await requestFreeChat(client, selectedModel, turnMessages);
      } catch (error) {
        const body = parseSdkError(error);
        const apiError = body?.error ?? {};
        if (error?.statusCode === 429) {
          console.error(`Free model request returned HTTP 429; limit_source: ${apiError?.metadata?.limit_source ?? 'not reported'}; remedy_hint: ${apiError?.metadata?.remedy_hint ?? apiError?.message ?? 'not provided'}`);
          const alternative = alternatives.find((model) => model.id !== selectedModel);
          if (!alternative) {
            console.error('No different free model is listed for the one allowed retry.');
            showPrompt();
            continue;
          }
          selectedModel = alternative.id;
          console.log(`Retrying once with ${selectedModel}.`);
          try {
            result = await requestFreeChat(client, selectedModel, turnMessages);
          } catch (retryError) {
            const retryBody = parseSdkError(retryError);
            const retryApiError = retryBody?.error ?? {};
            if (retryError?.statusCode === 429) {
              console.error(`Retry returned HTTP 429; limit_source: ${retryApiError?.metadata?.limit_source ?? 'not reported'}; remedy_hint: ${retryApiError?.metadata?.remedy_hint ?? retryApiError?.message ?? 'not provided'}`);
              showPrompt();
              continue;
            }
            if (retryError?.statusCode === 401) {
              handleUnauthorized(retryBody);
              break;
            }
            throw retryError;
          }
        } else if (error?.statusCode === 401) {
          handleUnauthorized(body);
          break;
        } else if (error?.statusCode === 402) {
          console.error(`Free model request returned HTTP 402. ${apiError?.metadata?.remedy_hint ?? apiError?.message ?? error.message}`);
          showPrompt();
          continue;
        } else {
          throw error;
        }
      }

      const reply = messageText(result.choices[0]?.message) || '(no text returned)';
      console.log(`AI> ${reply}`);
      messages.push({ role: 'user', content }, { role: 'assistant', content: reply });
      showPrompt();
    }
  } finally {
    terminal.close();
  }
}

async function freeChat() {
  const models = await getFreeModels();
  if (process.exitCode) return;
  if (models.length === 0) {
    console.log('No free text-chat model is currently listed in the live catalog.');
    return;
  }

  const client = new OpenRouter({ apiKey });
  const requested = models[0];
  const completed = await sendFreeChat(client, requested.id);
  if (!completed) {
    const alternative = models.find((model) => model.id !== requested.id);
    if (!alternative) {
      console.log('No different free text-chat model is currently listed for the one allowed retry.');
      return;
    }
    console.log(`Retrying once with a different live free model: ${alternative.id}`);
    await sendFreeChat(client, alternative.id);
  }
}

const command = process.argv[2] ?? 'run';
if (command === 'balance') {
  await checkBalance();
} else if (command === 'chat') {
  await chat();
} else if (command === 'free') {
  await freeChat();
} else if (command === 'cli') {
  await freeCli();
} else if (command === 'run') {
  const balance = await checkBalance();
  if (process.exitCode || balance?.balance === 0) process.exitCode ||= 1;
  else await chat();
} else {
  throw new Error('Usage: node scripts/openrouter.mjs [balance|chat|free|cli|run]');
}
