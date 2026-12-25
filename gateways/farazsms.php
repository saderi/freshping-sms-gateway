<?php

    function farazsms_send($apiKey, $receptor, $message)
    {
        global $lineNumbers, $farazsmsBaseUrl;

        $lineNumber = '';
        if (isset($lineNumbers['farazsms'])) {
            $lineNumber = $lineNumbers['farazsms'];
        }

        $baseUrl = 'https://api.farazsms.com';
        if (!empty($farazsmsBaseUrl)) {
            $baseUrl = rtrim($farazsmsBaseUrl, '/');
        }

        $payload = json_encode(array(
            'text' => $message,
            'recipients' => array($receptor),
            'line_number' => $lineNumber,
            'number_format' => 'english',
        ));

        try
        {
            $ch = curl_init($baseUrl . '/ws/v1/sms/simple');
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_HTTPHEADER, array(
                'Api-Key: ' . $apiKey,
                'Content-Type: application/json',
                'Accept: application/json',
            ));
            curl_setopt($ch, CURLOPT_POSTFIELDS, $payload);

            $result = curl_exec($ch);
            if ($result === false) {
                $error = curl_error($ch);
                curl_close($ch);
                return $error;
            }
            curl_close($ch);
            return $result;
        }
        catch(Exception $ex)
        {
            return $ex->getMessage();
        }

    }
