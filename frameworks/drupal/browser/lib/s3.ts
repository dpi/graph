import { createHash, createHmac } from 'node:crypto';

/**
 * The dev stack RustFS (the s3 service in DDEV, the s3 container in CI), as the site reaches it.
 *
 * The credentials are the dev server's (.ddev/docker-compose.s3.yaml).
 */
const ENDPOINT = process.env.S3_URL ?? 'http://s3:9000';
const KEY = 'graph';
const SECRET = 'graph-secret';
const REGION = 'us-east-1';

/**
 * Changes a bucket behind Drupal's back, as another program with the credentials would.
 *
 * Each request is signed with AWS Signature Version 4, without signing the payload.
 */
export class S3 {
  constructor(readonly bucket: string) {}

  /** Puts an object in the bucket. */
  async put(key: string, body: Buffer) {
    await this.send('PUT', key, body);
  }

  /** Deletes an object from the bucket. */
  async delete(key: string) {
    await this.send('DELETE', key);
  }

  private async send(method: string, key: string, body?: Buffer) {
    const url = new URL(`/${this.bucket}/${key.split('/').map(encodeURIComponent).join('/')}`, ENDPOINT);
    const date = new Date().toISOString().replace(/[-:]|\.\d{3}/g, '');
    const day = date.slice(0, 8);
    const headers: Record<string, string> = {
      host: url.host,
      'x-amz-content-sha256': 'UNSIGNED-PAYLOAD',
      'x-amz-date': date,
    };
    const names = Object.keys(headers).sort();
    const request = [
      method,
      url.pathname,
      '',
      ...names.map((name) => `${name}:${headers[name]}`),
      '',
      names.join(';'),
      'UNSIGNED-PAYLOAD',
    ].join('\n');
    const scope = `${day}/${REGION}/s3/aws4_request`;
    const toSign = ['AWS4-HMAC-SHA256', date, scope, createHash('sha256').update(request).digest('hex')].join('\n');
    let signingKey: Buffer = createHmac('sha256', `AWS4${SECRET}`).update(day).digest();
    for (const part of [REGION, 's3', 'aws4_request']) {
      signingKey = createHmac('sha256', signingKey).update(part).digest();
    }
    const signature = createHmac('sha256', signingKey).update(toSign).digest('hex');

    const { host: _host, ...sent } = headers;
    const response = await fetch(url, {
      method,
      body,
      headers: {
        ...sent,
        authorization: `AWS4-HMAC-SHA256 Credential=${KEY}/${scope}, SignedHeaders=${names.join(';')}, Signature=${signature}`,
      },
    });
    if (!response.ok) {
      throw new Error(`${method} ${url} answered ${response.status}: ${await response.text()}`);
    }
  }
}
